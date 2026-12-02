// The spam check a GRO form carries (Blocks/FormCaptcha.php): its provider's
// id in data-gl-captcha and the site key it gets a token with in
// data-gl-captcha-key. A provider's script loads once a page, and only once a
// visitor reaches for such a form or submits one: a page whose forms carry
// none never loads it. Whatever goes wrong — a blocked script, an ad blocker,
// the page's CSP, ten seconds without a token — the form goes without one,
// and GRO decides (docs/FORMS.md → Spam protection).

import { all, create } from './dom';

export interface Captcha {
  provider: string;
  siteKey: string;
}

// What it takes to get a token from one provider.
interface Provider {
  // Its script for siteKey, loaded once a page, for form: settles once the
  // provider can hand out a token, or fails.
  load: (siteKey: string, form: HTMLFormElement) => Promise<void>;
  // A token for one submit, once loaded.
  token: (siteKey: string) => PromiseLike<unknown>;
}

type Method = (...args: unknown[]) => unknown;

// A site key as FormCaptcha prints one: nothing else goes into a script URL.
const SITE_KEY = /^[A-Za-z0-9_-]{10,100}$/;
// GRO's cap on a token; the route drops a longer one anyway.
const MAX_TOKEN_LENGTH = 6000;
// How long a submit waits for its token, the script's load included.
const TIMEOUT_MS = 10000;

// GRO's own check: Google reCAPTCHA Enterprise with GRO's site key, which GRO
// assesses for this action and no other.
const ACTION = 'form_submit';
const ENTERPRISE_JS = 'https://www.google.com/recaptcha/enterprise.js?render=';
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

// One of grecaptcha.enterprise's methods, bound, or null while
// enterprise.js has not put it there.
const enterprise = (name: string): Method | null => {
  try {
    const api = (recaptcha() as { enterprise?: Record<string, unknown> })
      ?.enterprise;
    const method = api ? api[name] : null;
    return typeof method === 'function' ? (method as Method).bind(api) : null;
  } catch {
    return null;
  }
};

// Whether the page had a reCAPTCHA, classic or Enterprise, before this
// script's first load: another plugin's (Kit, Contact Form 7…).
let foreign: boolean | undefined;
// Whether every badge stays in sight from now on, this script's own too:
// another plugin's reCAPTCHA has added its badge since this script hid its
// own, or a form without the notice has used reCAPTCHA (a page cached before
// the form had the check).
let shown = false;
// The keys whose load's badge has not come yet.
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

const loads = new Map<string, Promise<void>>();
// Per key, what stops hideOwnBadge() looking.
const looking = new Map<string, () => void>();

// Hides the badge siteKey's load puts on the page as it arrives, and no
// other: not one already there, nor one another plugin's reCAPTCHA adds
// once this load's has come, where that plugin's notice may be its badge.
// On a page that had a reCAPTCHA first, every badge stays: one arriving may
// be that one's. It awaits the badge until it comes, a token comes without
// one (Google hands out none before its badge is in the page) or the load
// fails: what it returns stops it. What it hid shows again at showAll().
const hideOwnBadge = (siteKey: string): (() => void) => {
  foreign = foreign ?? recaptcha() !== undefined;
  if (foreign || shown) {
    return () => undefined;
  }
  if (!awaiting.size && !hid.size) {
    seen = new Set(all(BADGE));
    observer = observer || new MutationObserver(look);
    // The whole page, read past a form named documentElement.
    observer.observe(all(':root')[0], { childList: true, subtree: true });
  }
  awaiting.add(siteKey);
  return () => {
    awaiting.delete(siteKey);
    if (!awaiting.size && !hid.size) {
      observer!.disconnect();
    }
  };
};

const loadEnterprise = (
  siteKey: string,
  form: HTMLFormElement
): Promise<void> => {
  // A form without the notice (a page cached before it had the check) has
  // nothing in place of the badge, which shows from now on.
  if (!Element.prototype.querySelector.call(form, NOTICE)) {
    showAll();
  }
  let load = loads.get(siteKey);
  if (!load) {
    load = new Promise<void>((resolve, reject) => {
      const stop = hideOwnBadge(siteKey);
      looking.set(siteKey, stop);
      const fail = (error?: unknown): void => {
        stop();
        reject(error);
      };
      const script = create('script') as HTMLScriptElement;
      script.src = ENTERPRISE_JS + siteKey;
      script.async = true;
      // Without grecaptcha.enterprise there is no ready() to call, and the
      // call throws.
      script.addEventListener('load', () => {
        try {
          enterprise('ready')!(() => resolve());
        } catch (error) {
          fail(error);
        }
      });
      // Blocked or unreachable: the next submit asks for it again.
      script.addEventListener('error', () => {
        loads.delete(siteKey);
        script.remove();
        fail();
      });
      Element.prototype.append.call(all('head')[0] || all('body')[0], script);
    });
    loads.set(siteKey, load);
  }
  return load;
};

const PROVIDERS = new Map<string, Provider>([
  [
    'gro',
    {
      load: loadEnterprise,
      // Throws, as the load does, without the method.
      token: siteKey =>
        Promise.resolve(
          enterprise('execute')!(siteKey, {
            action: ACTION,
          })
        ).then(token => {
          looking.get(siteKey)?.();
          return token;
        }),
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
    load(captcha, form).catch(() => undefined);
  };
  GESTURES.forEach(type => form.addEventListener(type, start));
  return stop;
};

// A token for one submit of form within TIMEOUT_MS, the script's load
// included, or null when there is none by then, for whatever reason. Never
// fails.
export const tokenFor = (
  captcha: Captcha,
  form: HTMLFormElement
): Promise<string | null> =>
  new Promise(resolve => {
    const timer = window.setTimeout(() => resolve(null), TIMEOUT_MS);
    const done = (token: unknown): void => {
      window.clearTimeout(timer);
      resolve(
        typeof token === 'string' &&
          token !== '' &&
          token.length <= MAX_TOKEN_LENGTH
          ? token
          : null
      );
    };
    load(captcha, form)
      .then(() => PROVIDERS.get(captcha.provider)!.token(captcha.siteKey))
      .then(done, () => done(null));
  });

// The check to submit once more with, after a refusal of the submit route's
// own: the one its 400 names, when it asked for a token (captcha_required:
// a page cached without the form's key, or a token that never came) or
// refused one made for another check than the one it names
// (captcha_failed: a page cached with a key GRO has replaced since). Else
// null.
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
