import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import path from 'path';
import type { Plugin } from 'vite';
import { defineConfig } from 'vite';

const WORDPRESS_GLOBALS = {
  '@wordpress/api-fetch': 'wp.apiFetch',
  '@wordpress/block-editor': 'wp.blockEditor',
  '@wordpress/blocks': 'wp.blocks',
  '@wordpress/components': 'wp.components',
  '@wordpress/data': 'wp.data',
  '@wordpress/element': 'wp.element',
  '@wordpress/i18n': 'wp.i18n',
};

// Rollup cannot split an IIFE build, and WordPress enqueues each script on
// its own, so every entry is its own `vite build --mode <name>`. The first
// one in `yarn build` empties the output directory.
const ENTRIES: Record<string, { input: string; output: string }> = {
  editor: {
    input: 'src/form/editor.tsx',
    output: 'form/editor.js',
  },
  view: {
    input: 'src/form/view.ts',
    output: 'form/view.js',
  },
  'content-gate-editor': {
    input: 'src/content-gate/editor.tsx',
    output: 'content-gate/editor.js',
  },
};

// The plugin's version, from the Version: line of grocerslist.php's header
// (the line WordPress reads), which the view script reports with each submit.
// The public mirror publishes blocks/ beside grocerslist.php too; a build with
// no such file or line gets '', which the submit route takes for no version.
const PLUGIN_VERSION = (() => {
  try {
    const header = readFileSync(
      new URL('../grocerslist.php', import.meta.url),
      'utf8'
    );
    return /^[ \t/*#@]*Version:[ \t]*(\S+)/im.exec(header)?.[1] ?? '';
  } catch {
    return '';
  }
})();

// The length of the view script's hash, in hex digits: what
// Blocks/ViewScriptFile.php accepts, what blocks/src/form/dom.ts finds the
// script by, and what FormRenderer's fallback to view.js knows a failed tag
// by.
const HASH_LENGTH = 16;

// The start of an IIFE as Rollup writes one: (function(a,b){"use strict";
const IIFE_START = /\(function\([^()]*\)\{(?:"use strict";)?/;

// esbuild puts the helpers it needs at this target (object spread, say)
// before the IIFE, where they are globals: each bundle's minified names then
// overwrite another's (the form and content-gate editor scripts load side by
// side) and anything else on the page with the same name. Vite moves them
// into the IIFE only in library mode, so this does it here: after esbuild has
// run on the chunk, in generateBundle.
const helpersInsideIife = (): Plugin => ({
  name: 'grocerslist:helpers-inside-iife',
  apply: 'build',
  enforce: 'post',
  generateBundle(_options, bundle) {
    Object.values(bundle).forEach(output => {
      if (output.type !== 'chunk') {
        return;
      }

      const start = output.code.search(IIFE_START);
      if (start <= 0) {
        return;
      }

      const helpers = output.code.slice(0, start);
      output.code = output.code
        .slice(start)
        .replace(IIFE_START, iife => iife + helpers);
    });
  },
});

// The view build writes the script twice, the same bytes under two names:
// form/view.<hash>.js, the name FormRenderer loads, and form/view.js, the one
// name of every release before, which a page cached then still asks for; and
// form/view.asset.php, which tells the plugin the first
// (Blocks/ViewScriptFile.php). A JavaScript optimizer can keep its minified
// copy of a file under a key made from the file's path alone, ?ver= dropped,
// and serve it for as long as it has it, the previous release's script after
// an update: a name that changes with the bytes is a file it has never seen.
// Hashed here, from the bytes as they ship (helpersInsideIife has run), not by
// Rollup's [hash], which it works out before generateBundle.
const viewScriptFiles = (): Plugin => ({
  name: 'grocerslist:view-script-files',
  apply: 'build',
  enforce: 'post',
  generateBundle(_options, bundle) {
    const view = bundle[ENTRIES.view.output];
    if (!view || view.type !== 'chunk') {
      return this.error(`The view build wrote no ${ENTRIES.view.output}`);
    }

    const hash = createHash('sha256').update(view.code).digest('hex');
    const file = `view.${hash.slice(0, HASH_LENGTH)}.js`;
    this.emitFile({
      type: 'asset',
      fileName: `form/${file}`,
      source: view.code,
    });
    this.emitFile({
      type: 'asset',
      fileName: 'form/view.asset.php',
      source:
        "<?php\n\nif (!defined('ABSPATH')) {\n    exit;\n}\n\n" +
        `return ['file' => '${file}'];\n`,
    });
  },
});

// Fails the build unless each script is one IIFE and nothing else: whatever
// sits beside it is a global on every page that loads the script. It checks
// the output, whatever put it there, so a Vite or Rollup whose IIFE the
// plugin above no longer finds cannot ship leaking scripts. A script written
// as an asset (the view script's hashed copy) is held to the same.
const oneIifePerScript = (): Plugin => ({
  name: 'grocerslist:one-iife-per-script',
  apply: 'build',
  enforce: 'post',
  generateBundle(_options, bundle) {
    Object.values(bundle).forEach(output => {
      if (output.type !== 'chunk' && !output.fileName.endsWith('.js')) {
        return;
      }

      const code =
        output.type === 'chunk'
          ? output.code
          : typeof output.source === 'string'
            ? output.source
            : Buffer.from(output.source).toString();
      const { body } = this.parse(code);
      const statement = body.length === 1 ? body[0] : null;
      const iife =
        statement !== null &&
        statement.type === 'ExpressionStatement' &&
        statement.expression.type === 'CallExpression' &&
        /^(Arrow)?FunctionExpression$/.test(statement.expression.callee.type);

      if (!iife) {
        this.error(
          `${output.fileName} must be one IIFE with nothing beside it: ` +
            `${body.length} top-level statements (see helpersInsideIife)`
        );
      }
    });
  },
});

export default defineConfig(({ mode }) => {
  const entry = ENTRIES[mode];
  if (!entry) {
    throw new Error(
      `Unknown build mode "${mode}", expected one of: ${Object.keys(ENTRIES).join(', ')}`
    );
  }

  return {
    plugins: [
      helpersInsideIife(),
      ...(mode === 'view' ? [viewScriptFiles()] : []),
      oneIifePerScript(),
    ],
    define: {
      __GL_PLUGIN_VERSION__: JSON.stringify(PLUGIN_VERSION),
    },
    esbuild: {
      jsx: 'transform',
      jsxFactory: 'createElement',
      jsxFragment: 'Fragment',
    },
    build: {
      outDir: path.resolve(
        process.cwd(),
        '../../build/grocerslist/blocks/dist'
      ),
      emptyOutDir: mode === Object.keys(ENTRIES)[0],
      manifest: false,
      target: 'es2017',

      rollupOptions: {
        input: entry.input,
        external: Object.keys(WORDPRESS_GLOBALS),

        output: {
          manualChunks: undefined,
          inlineDynamicImports: true,
          format: 'iife',
          globals: WORDPRESS_GLOBALS,
          entryFileNames: entry.output,
        },
      },
    },
  };
});
