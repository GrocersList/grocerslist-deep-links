<?php

namespace GrocersList\Blocks;

/**
 * The file the form's view script loads from, under the plugin's root. The
 * build writes the script twice, the same bytes under two names:
 * blocks/dist/form/view.<hash>.js, named after its contents, and
 * blocks/dist/form/view.js, the one name of every release before, which a
 * page cached then still asks for; view.asset.php beside them returns
 * ['file' => 'view.<hash>.js']. A JavaScript optimizer can keep its minified
 * copy of a file under a key made from the file's path alone, ?ver= dropped,
 * and serve that copy for as long as it has it: after an update, the previous
 * release's script with the new markup. A name that changes with the contents
 * is a file it has never seen (docs/FORMS.md, "The view script's file name").
 *
 * view.js wherever the manifest cannot say: there is none (a checkout never
 * built), it fails to load or returns anything but an array, its file is not
 * view.<16 hex digits>.js, or that file is not there (an update caught
 * halfway). Never an error. Read once: the plugin makes one, for the one
 * FormRenderer (Plugin::register()).
 */
class ViewScriptFile
{
    /** The script's one name before GL-3081, which the build still writes. */
    public const FALLBACK = 'blocks/dist/form/view.js';

    private const DIR = 'blocks/dist/form/';
    private const MANIFEST = 'view.asset.php';

    /** The name the build gives it (blocks/vite.config.ts), and nothing with a path in it. */
    private const HASHED = '/^view\.[0-9a-f]{16}\.js\z/';

    private string $root;

    private ?string $path = null;

    /**
     * @param string|null $root The plugin's root directory; this plugin's when null.
     */
    public function __construct(?string $root = null)
    {
        $this->root = $root ?? dirname(__DIR__, 2);
    }

    /**
     * The script's path under the plugin's root, for plugins_url().
     */
    public function path(): string
    {
        return $this->path ??= $this->resolve();
    }

    private function resolve(): string
    {
        $dir = $this->root . '/' . self::DIR;
        $manifest = $dir . self::MANIFEST;
        if (!is_file($manifest) || !is_readable($manifest)) {
            return self::FALLBACK;
        }

        try {
            $asset = include $manifest;
        } catch (\Throwable $e) {
            return self::FALLBACK;
        }

        $file = is_array($asset) && isset($asset['file']) && is_string($asset['file']) ? $asset['file'] : '';

        // The name first: a path with a NUL byte in it is an error to ask
        // the file system about.
        return preg_match(self::HASHED, $file) === 1 && is_file($dir . $file) && is_readable($dir . $file)
            ? self::DIR . $file
            : self::FALLBACK;
    }
}
