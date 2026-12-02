<?php

namespace GrocersList\Blocks;

use GrocersList\Settings\PluginSettings;

/**
 * The spam check a GRO form carries: a captcha provider, by its id, and the
 * site key the visitor's browser gets a token with. FormRenderer prints both
 * on the <form> (data-gl-captcha, data-gl-captcha-key) and, after the status
 * line, what the provider needs there (markup()); the view script
 * (blocks/src/form/captcha.ts, keyed by the same ids) loads the provider once
 * the visitor reaches for the form and sends its token as captchaToken; the
 * submit route checks the token itself or passes it on to GRO (docs/FORMS.md
 * → Spam protection).
 *
 * forConfig() is the one rule, for the render and for the submit route:
 *
 * - spamProtection.enabled exactly false in the form's config (the
 *   creator's switch in GRO, off): no check, whatever the site's settings.
 * - the site's provider (PluginSettings) reCAPTCHA v3 or Turnstile, with
 *   both its keys saved: that provider, with the creator's site key, the
 *   token checked on this site (Service\CaptchaVerifier). Whatever GRO
 *   sends otherwise, a config from a GRO before the check included: the
 *   creator's own keys are their own choice.
 * - else GRO's own (PROVIDER_GRO): Google reCAPTCHA Enterprise,
 *   score-based, with GRO's site key, the token checked by GRO, when the
 *   config's spamProtection.enabled is exactly true and GRO sends its key
 *   (spamProtection.groManaged.siteKey). Any other config has none, and the
 *   form renders and submits as it always has.
 */
class FormCaptcha
{
    public const PROVIDER_GRO = PluginSettings::CAPTCHA_GRO;
    public const PROVIDER_RECAPTCHA_V3 = PluginSettings::CAPTCHA_RECAPTCHA_V3;
    public const PROVIDER_TURNSTILE = PluginSettings::CAPTCHA_TURNSTILE;

    /** The longest token GRO takes; a longer one goes as none. */
    public const MAX_TOKEN_LENGTH = 6000;

    /** What GRO's submit payload names an own provider by. */
    private const GRO_NAMES = [
        self::PROVIDER_RECAPTCHA_V3 => 'RECAPTCHA_V3',
        self::PROVIDER_TURNSTILE    => 'TURNSTILE',
    ];

    /**
     * A key as the plugin prints and keeps it: a site key on the form and,
     * through the view script, in the provider's script URL, and a secret
     * key saved for one. GRO's JSON is still only data here, and the
     * grocerslist_form_config and grocerslist_popup_config filters can
     * change it. \z, not $, which would let a line break through.
     */
    private const KEY = '/^[A-Za-z0-9_-]{10,100}\z/';

    private string $provider;
    private string $siteKey;
    private bool $groTakesCaptcha;

    private function __construct(string $provider, string $siteKey, bool $groTakesCaptcha)
    {
        $this->provider = $provider;
        $this->siteKey = $siteKey;
        $this->groTakesCaptcha = $groTakesCaptcha;
    }

    /**
     * The spam check a form's config and the site's settings ask for, or
     * null for none.
     *
     * @param mixed $config
     */
    public static function forConfig($config): ?self
    {
        if (!is_array($config)) {
            return null;
        }

        $protection = isset($config['spamProtection']) && is_array($config['spamProtection'])
            ? $config['spamProtection']
            : null;
        if ($protection !== null && ($protection['enabled'] ?? null) === false) {
            return null;
        }

        $provider = PluginSettings::getCaptchaProvider();
        if ($provider !== self::PROVIDER_GRO) {
            $siteKey = PluginSettings::getCaptchaSiteKey($provider);
            if (self::isKey($siteKey) && self::isKey(PluginSettings::getCaptchaSecretKey($provider))) {
                return new self($provider, $siteKey, $protection !== null);
            }
        }

        $gro = isset($protection['groManaged']) && is_array($protection['groManaged']) ? $protection['groManaged'] : [];
        $siteKey = $gro['siteKey'] ?? null;

        return ($protection['enabled'] ?? null) === true && is_string($siteKey) && self::isKey($siteKey)
            ? new self(self::PROVIDER_GRO, $siteKey, true)
            : null;
    }

    /**
     * Whether $value is a key the plugin prints or keeps: 10 to 100 letters,
     * digits, "_" or "-".
     *
     * @param mixed $value
     */
    public static function isKey($value): bool
    {
        return is_string($value) && preg_match(self::KEY, $value) === 1;
    }

    public function provider(): string
    {
        return $this->provider;
    }

    public function siteKey(): string
    {
        return $this->siteKey;
    }

    /**
     * Whether this site checks the token (the creator's own keys), not GRO.
     */
    public function isOwn(): bool
    {
        return $this->provider !== self::PROVIDER_GRO;
    }

    /**
     * The <form>'s attributes the view script reads, each after a space.
     */
    public function formAttributes(): string
    {
        return ' data-gl-captcha="' . esc_attr($this->provider) . '"'
            . ' data-gl-captcha-key="' . esc_attr($this->siteKey) . '"';
    }

    /**
     * What the form prints after its status line for the check.
     *
     * For a reCAPTCHA, GRO's or the creator's own, what Google asks of a page
     * that hides its badge, as the view script does with a badge its own
     * load put there: the text it gives, and no links. Since 2026-04-02
     * Google processes reCAPTCHA's data for its customer and asks sites to
     * drop the references to its own Privacy Policy and Terms the notice
     * used to carry (docs/FORMS.md → Spam protection).
     *
     * For Turnstile, which asks for no notice, the empty box its widget
     * renders into when Cloudflare needs the visitor to interact; until then
     * it takes no room (assets/blocks/form/style.css).
     */
    public function markup(): string
    {
        if ($this->provider === self::PROVIDER_TURNSTILE) {
            return '<div class="gl-form__captcha"></div>';
        }

        return '<p class="gl-form__legal">' . esc_html__('This site is protected by reCAPTCHA.', 'grocers-list') . '</p>';
    }

    /**
     * What GRO's submit payload carries for GRO's own check: its provider,
     * and the visitor's token unless they sent none ('').
     *
     * @return array{provider: string, token?: string}
     */
    public function payload(string $token): array
    {
        $captcha = ['provider' => 'GRO'];
        if ($token !== '') {
            $captcha['token'] = $token;
        }

        return $captcha;
    }

    /**
     * What GRO's submit payload carries once this site has verified the
     * token for the creator's own check; null when the form's config carried
     * no spamProtection, which is how the plugin knows GRO takes the member
     * (GRO checks its body strictly, and a GRO before the check refuses one
     * it does not know).
     *
     * @return array{provider: string, verified: true}|null
     */
    public function verifiedPayload(): ?array
    {
        return $this->groTakesCaptcha && isset(self::GRO_NAMES[$this->provider])
            ? ['provider' => self::GRO_NAMES[$this->provider], 'verified' => true]
            : null;
    }

    /**
     * The token a submission carries, else '': printable ASCII, as a
     * provider's token is, of at most MAX_TOKEN_LENGTH. Anything else goes as
     * no token, which GRO decides on like any other, rather than refusing the
     * submission here.
     *
     * @param mixed $token
     */
    public static function token($token): string
    {
        return is_string($token)
            && strlen($token) <= self::MAX_TOKEN_LENGTH
            && preg_match('/^[\x21-\x7E]+\z/', $token) === 1
            ? $token
            : '';
    }
}
