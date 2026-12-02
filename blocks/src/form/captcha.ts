// The spam check a GRO form carries (Blocks/FormCaptcha.php): its provider's
// id in data-gl-captcha and the site key it gets a token with in
// data-gl-captcha-key. GRO's own check (gro), or one the creator brought keys
// for: Google reCAPTCHA v3 (recaptcha_v3) or Cloudflare Turnstile
// (turnstile). A provider's script loads once a page, and only once a visitor
// reaches for such a form or submits one: a page whose forms carry none never
// loads it. Whatever goes wrong — a blocked script, an ad blocker, the page's
// CSP, ten seconds without a token — the form goes without one, and the
// submit route or GRO decides (docs/FORMS.md → Spam protection). A widget
// that asks the visitor (Turnstile's challenge) is waited on instead, until
// they answer or the provider ends it.

import { all, create } from './dom';

export interface Captcha {
  provider: string;
  siteKey: string;
}

// What it takes to get a token from one provider.
interface Provider {
  // Its script, loaded once a page (for siteKey, where its URL carries the
  // key), for form: settles once the provider can hand out a token, or fails.
  load: (siteKey: string, form: HTMLFormElement) => Promise<void>;
  // A token for one submit of form, once loaded. A provider whose widget
  // asks the visitor first calls asking() when it does.
  token: (
    siteKey: string,
    form: HTMLFormElement,
    asking: () => void
  ) => PromiseLike<unknown>;
  // Once a submit has sent form's token: what the next submit needs for a
  // fresh one, where a token is good for one check only.
  spent?: (siteKey: string, form: HTMLFormElement) => void;
  // The provider's own code for refusing siteKey in this browser, for form:
  // a key or a host it does not take, which is the creator's to fix.
  refused?: (siteKey: string, form: HTMLFormElement) => string | null;
}

type Method = (...args: unknown[]) => unknown;

const noop = (): void => undefined;

// A site key as FormCaptcha prints one: nothing else goes into a script URL.
const SITE_KEY = /^[A-Za-z0-9_-]{10,100}$/;
// GRO's cap on a token; the route drops a longer one anyway.
const MAX_TOKEN_LENGTH = 6000;
// How long a submit waits for its token, the script's load included, unless
// the provider's widget asks the visitor first (tokenFor()).
const TIMEOUT_MS = 10000;

// The action every token is asked for, and the one GRO and the submit route
// check it was made for.
const ACTION = 'form_submit';
// GRO's own check: Google reCAPTCHA Enterprise with GRO's site key.
const ENTERPRISE_JS = 'https://www.google.com/recaptcha/enterprise.js?render=';
// The creator's own reCAPTCHA v3: Google's classic script, with their key.
const RECAPTCHA_JS = 'https://www.google.com/recaptcha/api.js?render=';
// The creator's own Turnstile, rendered by this script into the form's box
// (TURNSTILE_BOX) rather than by Cloudflare's into whatever it finds.
const TURNSTILE_JS =
  'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
// The box FormCaptcha prints in a form Turnstile protects.
const TURNSTILE_BOX = 'gl-form__captcha';
// The box's class while Cloudflare keeps its widget out of sight: out of the
// form's flow, so it takes no room, not even a gap (style.css).
const TURNSTILE_HIDDEN = `${TURNSTILE_BOX}--hidden`;
// Cloudflare's flexible widget fills its box from 300px up and overflows a
// narrower one; its compact one is 150px wide (Widget sizes).
const FLEXIBLE_MIN = 300;
// What a form's own width takes either side of the box it holds.
const FORM_SIDES = [
  'padding-left',
  'padding-right',
  'border-left-width',
  'border-right-width',
];
// What a box this script makes goes before, as FormCaptcha's would: the
// notice of a page cached with a reCAPTCHA, or the honeypot.
const TURNSTILE_BEFORE = ['.gl-form__legal', '.gl-form__hp'];
// Cloudflare's client-side error codes for a site key it does not take
// (invalid, unknown, for another region, disabled) or a host the widget does
// not list: the same for every visitor and the creator's to fix, so a submit
// without a token reports them for the settings page
// (PluginSettings::CAPTCHA_KEY_REFUSALS). Never a timeout, a failed
// challenge or a blocked iframe, which are one visitor's.
const KEY_REFUSALS = [
  '110100',
  '110110',
  '110200',
  '400020',
  '400021',
  '400070',
];
// The badge Google floats over the page, which a page may hide where it
// shows "This site is protected by reCAPTCHA." instead, as FormCaptcha prints
// in the form (NOTICE).
const BADGE = '.grecaptcha-badge';
const NOTICE = '.gl-form__legal';
// What reaching for a form is: a press or an entry inside it. Not a key on
// its own: Tab and Escape (the popup's) only pass through the form or leave
// it, Shift and a shortcut enter nothing, and a key that types a character
// sends an input too.
const GESTURES = ['pointerdown', 'input'];

// The page's grecaptcha, read past whatever stands in for it: a frame of
// that name throws when read.
const recaptcha = (): unknown => {
  try {
    return (window as unknown as { grecaptcha?: unknown }).grecaptcha;
  } catch {
    return null;
  }
};

// A method of what the page has at path (grecaptcha.enterprise, grecaptcha,
// turnstile), bound, or null while its script has not put it there. Read
// past whatever stands in for it, as recaptcha() is.
const method = (path: string[], name: string): Method | null => {
  try {
    const api = path.reduce<unknown>(
      (at, key) => (at as Record<string, unknown> | null | undefined)?.[key],
      window
    ) as Record<string, unknown> | null | undefined;
    const found = api ? api[name] : null;
    return typeof found === 'function' ? (found as Method).bind(api) : null;
  } catch {
    return null;
  }
};

const enterprise = (name: string) => method(['grecaptcha', 'enterprise'], name);
const classic = (name: string) => method(['grecaptcha'], name);
const turnstile = (name: string) => method(['turnstile'], name);

const inForm = (form: HTMLFormElement, selector: string): Element | null =>
  Element.prototype.querySelector.call(form, selector);

// Whether the page had a reCAPTCHA, classic or Enterprise, before this
// script's first load of one: another plugin's (Kit, Contact Form 7…).
let foreign: boolean | undefined;
// Whether every badge stays in sight from now on, this script's own too:
// another plugin's reCAPTCHA has added its badge since this script hid its
// own, or a form without the notice has used reCAPTCHA (a page cached before
// the form had a reCAPTCHA).
let shown = false;
// The scripts, by URL, whose load's badge has not come yet.
const awaiting = new Set<string>();
// The badges this script hid, each with the visibility it had inline.
const hid = new Map<HTMLElement, [string, string]>();
// The badges on the page as the observer started, and those come since.
let seen = new Set<Element>();
// The page's one, on while a load awaits its badge or a badge is hidden.
let observer: MutationObserver | undefined;

// Puts back what this script hid, as it was, and hides nothing from now on.
const showAll = (): void => {
  shown = true;
  hid.forEach(([value, priority], badge) =>
    badge.style.setProperty('visibility', value, priority)
  );
  hid.clear();
  observer?.disconnect();
};

// showAll(), once the page shows the notice nowhere while this script hides
// a badge or awaits one to hide: the popup has closed, or a gate has opened
// in place of its form, and the notice the badge was hidden beside went with
// it. A notice counts where the page draws it (it has a box), as a form's
// further down the page does, and one in a closed popup does not.
export const showBadgeIfNoNotice = (): void => {
  if (
    !shown &&
    (hid.size > 0 || awaiting.size > 0) &&
    !all(NOTICE).some(
      notice => Element.prototype.getClientRects.call(notice).length > 0
    )
  ) {
    showAll();
  }
};

// A new badge is the one a load awaits, hidden as it arrives. Any other is
// another plugin's reCAPTCHA arriving after this script's, whose badge
// Google renders hidden itself (data-style="none"): this script's shows
// again, so the page keeps one, and that one is left as it is.
const look = (): void => {
  const fresh = all<HTMLElement>(BADGE).filter(badge => !seen.has(badge));
  fresh.forEach(badge => seen.add(badge));
  if (fresh.length && !awaiting.size) {
    showAll();
  } else if (fresh.length) {
    awaiting.clear();
    fresh.forEach(badge => {
      const style = badge.style;
      hid.set(badge, [
        style.getPropertyValue('visibility'),
        style.getPropertyPriority('visibility'),
      ]);
      style.setProperty('visibility', 'hidden', 'important');
    });
  }
};

// By script URL.
const loads = new Map<string, Promise<void>>();
// Per script, what stops hideOwnBadge() looking.
const looking = new Map<string, () => void>();

// Hides the badge src's load puts on the page as it arrives, and no other:
// not one already there, nor one another plugin's reCAPTCHA adds once this
// load's has come, where that plugin's notice may be its badge. On a page
// that had a reCAPTCHA first, every badge stays: one arriving may be that
// one's. It awaits the badge until it comes, a token comes without one
// (Google hands out none before its badge is in the page) or the load fails:
// what it returns stops it. What it hid shows again at showAll().
const hideOwnBadge = (src: string): (() => void) => {
  foreign = foreign ?? recaptcha() !== undefined;
  if (foreign || shown) {
    return noop;
  }
  if (!awaiting.size && !hid.size) {
    seen = new Set(all(BADGE));
    observer = observer || new MutationObserver(look);
    // The whole page, read past a form named documentElement.
    observer.observe(all(':root')[0], { childList: true, subtree: true });
  }
  awaiting.add(src);
  return () => {
    awaiting.delete(src);
    if (!awaiting.size && !hid.size) {
      observer!.disconnect();
    }
  };
};

// Adds src to the page, once, and settles once ready() has its provider
// ready to hand out tokens. One of Google's (badge) has its badge hidden. A
// script that fails to load is asked for again at the next submit.
const loadScript = (
  src: string,
  ready: (done: () => void) => void,
  badge: boolean
): Promise<void> => {
  let load = loads.get(src);
  if (!load) {
    load = new Promise<void>((resolve, reject) => {
      const stop = badge ? hideOwnBadge(src) : noop;
      looking.set(src, stop);
      const fail = (error?: unknown): void => {
        stop();
        reject(error);
      };
      const script = create('script') as HTMLScriptElement;
      script.src = src;
      script.async = true;
      // Without the provider's ready() there is nothing to call, and the
      // call throws.
      script.addEventListener('load', () => {
        try {
          ready(() => resolve());
        } catch (error) {
          fail(error);
        }
      });
      // Blocked or unreachable: the next submit asks for it again.
      script.addEventListener('error', () => {
        loads.delete(src);
        script.remove();
        fail();
      });
      Element.prototype.append.call(all('head')[0] || all('body')[0], script);
    });
    loads.set(src, load);
  }
  return load;
};

// Google's reCAPTCHA through api: GRO's Enterprise or the creator's classic
// v3. Both throw, as the load does, without the method they call.
const google = (
  script: string,
  api: (name: string) => Method | null
): Provider => ({
  load: (siteKey, form) => {
    // A form without the notice (a page cached before it had a reCAPTCHA)
    // has nothing in place of the badge, which shows from now on.
    if (!inForm(form, NOTICE)) {
      showAll();
    }
    return loadScript(script + siteKey, done => void api('ready')!(done), true);
  },
  token: siteKey =>
    Promise.resolve(api('execute')!(siteKey, { action: ACTION })).then(
      token => {
        looking.get(script + siteKey)?.();
        return token;
      }
    ),
});

// One form's Turnstile widget.
interface Widget {
  siteKey: string;
  box: Element;
  // What render() answered, which reset() and remove() take.
  id: unknown;
  // The token the widget handed out that no submit has sent yet, or the
  // wait for it; and what ends that wait.
  pending: Promise<unknown> | null;
  settle: ((token: unknown) => void) | null;
  fail: ((error?: unknown) => void) | null;
  // Whether Cloudflare shows it asking the visitor to interact, and what the
  // submit waiting on it does then.
  asking: boolean;
  onAsk: (() => void) | null;
  // Cloudflare's code for refusing its key or the host (KEY_REFUSALS), until
  // a token comes.
  refused: string | null;
}

const widgets = new WeakMap<HTMLFormElement, Widget>();

// form's box for the widget: FormCaptcha's, or, on a page cached before the
// creator chose Turnstile, one made where FormCaptcha would have printed it.
const boxIn = (form: HTMLFormElement): Element => {
  const printed = inForm(form, `.${TURNSTILE_BOX}`);
  if (printed) {
    return printed;
  }
  const box = create('div');
  box.className = TURNSTILE_BOX;
  const next = TURNSTILE_BEFORE.map(selector => inForm(form, selector)).find(
    Boolean
  );
  if (next) {
    Element.prototype.before.call(next, box);
  } else {
    Element.prototype.append.call(form, box);
  }
  return box;
};

// How wide form's box is once it shows: the form's content box, the form
// less its padding and border (a boxed form with a banner pads its <form>,
// style.css, and a theme may). Read off the form, as an empty or hidden box
// has no width of its own.
const roomIn = (form: HTMLFormElement): number => {
  const style = window.getComputedStyle(form);
  return FORM_SIDES.reduce(
    (width, side) => width - (parseFloat(style.getPropertyValue(side)) || 0),
    Element.prototype.getBoundingClientRect.call(form).width
  );
};

// Ends a wait on the widget, if any (error rejects it), and drops its token.
// Whatever it asked the visitor is over.
const forget = (widget: Widget, error?: unknown): void => {
  widget.fail?.(error);
  widget.pending = null;
  widget.settle = null;
  widget.fail = null;
  widget.asking = false;
  widget.onAsk = null;
};

// Starts the widget over. Cloudflare's reset() takes one it was showing out
// of sight, and the box out of the flow with it.
const reset = (widget: Widget): void => {
  const method = turnstile('reset');
  if (method) {
    method(widget.id);
    widget.box.classList.add(TURNSTILE_HIDDEN);
  }
};

// form's widget for siteKey, rendered on its first use: hidden unless
// Cloudflare needs the visitor to interact, and asked for a token only when
// a submit wants one. A widget for another key (a refusal naming a key the
// creator has changed since) goes.
const widgetIn = (form: HTMLFormElement, siteKey: string): Widget => {
  const held = widgets.get(form);
  if (held && held.siteKey === siteKey) {
    return held;
  }
  if (held) {
    forget(held);
    widgets.delete(form);
    turnstile('remove')?.(held.id);
  }
  const box = boxIn(form);
  const widget: Widget = {
    siteKey,
    box,
    id: null,
    pending: null,
    settle: null,
    fail: null,
    asking: false,
    onAsk: null,
    refused: null,
  };
  box.classList.add(TURNSTILE_HIDDEN);
  widget.id = turnstile('render')!(box, {
    sitekey: siteKey,
    action: ACTION,
    appearance: 'interaction-only',
    execution: 'execute',
    // Flexible, as wide as the box, where it fits. Else compact, which a box
    // narrower than 150px too (a column on a phone) overflows by the
    // difference only. Measured once, as the widget is rendered once.
    size: roomIn(form) < FLEXIBLE_MIN ? 'compact' : 'flexible',
    // The token goes in the submit's JSON, not a field of the form's own.
    'response-field': false,
    // Cloudflare is about to show the widget: the box takes room for it
    // until a reset() puts both out of sight. Not at after-interactive-
    // callback: an answered widget stays in sight ("Success!") until then.
    // A submit waiting on it waits for the visitor from now on.
    'before-interactive-callback': () => {
      box.classList.remove(TURNSTILE_HIDDEN);
      widget.asking = true;
      widget.onAsk?.();
    },
    // A token that comes after its submit stopped waiting is kept for the
    // next one.
    callback: (token: unknown) => {
      widget.asking = false;
      widget.onAsk = null;
      widget.refused = null;
      if (widget.settle) {
        widget.settle(token);
        widget.settle = null;
        widget.fail = null;
      } else {
        widget.pending = Promise.resolve(token);
      }
    },
    // Handled: no exception of Cloudflare's own in the page's console. Its
    // code, Cloudflare's first argument, is kept when it refuses the key or
    // the host.
    'error-callback': (code: unknown) => {
      if (KEY_REFUSALS.includes(String(code))) {
        widget.refused = String(code);
      }
      forget(widget);
      return true;
    },
    'expired-callback': () => forget(widget),
    // The visitor did not interact in time: the next submit starts over.
    'timeout-callback': () => {
      forget(widget);
      reset(widget);
    },
  });
  if (widget.id === undefined || widget.id === null) {
    throw new Error('Turnstile rendered no widget');
  }
  widgets.set(form, widget);
  return widget;
};

const PROVIDERS = new Map<string, Provider>([
  ['gro', google(ENTERPRISE_JS, enterprise)],
  ['recaptcha_v3', google(RECAPTCHA_JS, classic)],
  [
    'turnstile',
    {
      // One script for every key: the key is the widget's.
      load: () =>
        loadScript(
          TURNSTILE_JS,
          done => {
            if (!turnstile('render')) {
              throw new Error('No turnstile.render');
            }
            done();
          },
          false
        ),
      token: (siteKey, form, asking) => {
        const widget = widgetIn(form, siteKey);
        widget.onAsk = asking;
        if (widget.pending) {
          // A wait an earlier submit stopped on, its widget asking already,
          // which Cloudflare does not say twice; or a token kept for this one.
          if (widget.asking) {
            asking();
          }
          return widget.pending;
        }
        const pending = new Promise<unknown>((resolve, reject) => {
          widget.settle = resolve;
          widget.fail = reject;
        });
        // Whoever waits on it hears how it ends; this only keeps a wait
        // nobody is on from reaching the console.
        pending.catch(noop);
        widget.pending = pending;
        try {
          turnstile('execute')!(widget.box);
        } catch (error) {
          forget(widget, error);
          throw error;
        }
        return pending;
      },
      // A Turnstile token is good for one check: the next submit gets a
      // fresh one, and a widget the visitor had to use goes out of sight.
      spent: (siteKey, form) => {
        const widget = widgets.get(form);
        if (widget && widget.siteKey === siteKey) {
          forget(widget);
          reset(widget);
        }
      },
      refused: (siteKey, form) => {
        const widget = widgets.get(form);
        return widget && widget.siteKey === siteKey ? widget.refused : null;
      },
    },
  ],
]);

// provider and siteKey as a check this script can run, else null: from a
// form's markup, or from the submit route's answer.
export const captchaOf = (
  provider: unknown,
  siteKey: unknown
): Captcha | null =>
  typeof provider === 'string' &&
  PROVIDERS.has(provider) &&
  typeof siteKey === 'string' &&
  SITE_KEY.test(siteKey)
    ? { provider, siteKey }
    : null;

// Starts loading captcha's provider for form at once; what goes wrong is a
// rejection.
const load = (captcha: Captcha, form: HTMLFormElement): Promise<void> => {
  try {
    return PROVIDERS.get(captcha.provider)!.load(captcha.siteKey, form);
  } catch (error) {
    return Promise.reject(error);
  }
};

// Loads the check on the visitor's first press or entry inside form, so that
// by the time it is submitted its token is usually a moment away. Never on a
// focus: the popup focuses its form's address as it opens, and a script's
// focus() is no visitor reaching for the form. What it returns stops waiting
// for one: a submit loads the check itself, and nothing after it needs it
// loaded again.
export const warm = (form: HTMLFormElement, captcha: Captcha): (() => void) => {
  const stop = (): void =>
    GESTURES.forEach(type => form.removeEventListener(type, start));
  const start = (): void => {
    stop();
    load(captcha, form).catch(noop);
  };
  GESTURES.forEach(type => form.addEventListener(type, start));
  return stop;
};

// A token for one submit of form within TIMEOUT_MS, the script's load
// included, or null when there is none by then, for whatever reason. Never
// fails. Once the provider's widget asks the visitor (asking() is called
// then), there is no time limit: it waits for their answer, which the
// provider ends with a token, or with its own timeout or error.
export const tokenFor = (
  captcha: Captcha,
  form: HTMLFormElement,
  asking: () => void = noop
): Promise<string | null> =>
  new Promise(resolve => {
    let waiting = true;
    const timer = window.setTimeout(() => {
      waiting = false;
      resolve(null);
    }, TIMEOUT_MS);
    const done = (token: unknown): void => {
      waiting = false;
      window.clearTimeout(timer);
      resolve(
        typeof token === 'string' &&
          token !== '' &&
          token.length <= MAX_TOKEN_LENGTH
          ? token
          : null
      );
    };
    const ask = (): void => {
      if (waiting) {
        window.clearTimeout(timer);
        asking();
      }
    };
    load(captcha, form)
      .then(() =>
        PROVIDERS.get(captcha.provider)!.token(captcha.siteKey, form, ask)
      )
      .then(done, () => done(null));
  });

// What captcha's provider itself refused its site key with in this browser,
// for form, for the submit route to keep for the settings page
// (FormsController::keyRefusal()): Cloudflare's code for a key or a host it
// does not take; else null. Google's scripts say nothing a page can read
// about a key they refuse.
export const keyRefusal = (
  captcha: Captcha,
  form: HTMLFormElement
): (Captcha & { code: string }) | null => {
  const code =
    PROVIDERS.get(captcha.provider)?.refused?.(captcha.siteKey, form) ?? null;
  return code
    ? { provider: captcha.provider, siteKey: captcha.siteKey, code }
    : null;
};

// Once a submit of form has sent a token for captcha. Never fails.
export const spent = (captcha: Captcha, form: HTMLFormElement): void => {
  try {
    PROVIDERS.get(captcha.provider)?.spent?.(captcha.siteKey, form);
  } catch {
    // The next submit gets a token as it can.
  }
};

// The check to submit once more with, after a refusal of the submit route's
// own: the one its 400 names, when it asked for a token (captcha_required:
// a page cached without the form's key, or a token that never came) or
// refused one made for another check than the one it names
// (captcha_failed: a page cached with a key or a provider changed since).
// Else null.
export const retryWith = (
  status: number,
  answer: { code?: unknown; captcha?: unknown } | null,
  sent: Captcha | null
): Captcha | null => {
  if (status !== 400 || !answer) {
    return null;
  }
  const named = answer.captcha as { provider?: unknown; siteKey?: unknown };
  const next = captchaOf(named?.provider, named?.siteKey);
  if (!next) {
    return null;
  }
  if (answer.code === 'captcha_required') {
    return next;
  }
  return answer.code === 'captcha_failed' &&
    (!sent || sent.provider !== next.provider || sent.siteKey !== next.siteKey)
    ? next
    : null;
};
