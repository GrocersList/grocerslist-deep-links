<?php

namespace GrocersList\Blocks;

/**
 * The spam check a GRO form carries: a captcha provider, by its id, and the
 * site key the visitor's browser gets a token with. FormRenderer prints both
 * on the <form> (data-gl-captcha, data-gl-captcha-key) and the notice the
 * provider asks for under it; the view script (blocks/src/form/
 * captcha.ts, keyed by the same ids) loads the provider once the visitor
 * reaches for the form and sends its token as captchaToken; the submit route
 * passes the token on to whoever checks it (docs/FORMS.md → Spam
 * protection).
 *
 * One provider so far, GRO's own (PROVIDER_GRO): Google reCAPTCHA
 * Enterprise, score-based, with GRO's site key, the token checked by GRO. A
 * form has it when its config's spamProtection.enabled is exactly true and
 * GRO sends its key (spamProtection.groManaged.siteKey). Any other config,
 * one from a GRO before the check included, has none, and the form renders
 * and submits as it always has.
 */
class FormCaptcha
{
    public const PROVIDER_GRO = 'gro';

    /** The longest token GRO takes; a longer one goes as none. */
    public const MAX_TOKEN_LENGTH = 6000;

    /**
     * A site key as the plugin prints it, on the form and, through the view
     * script, in the provider's script URL: GRO's JSON is still only data
     * here, and the grocerslist_form_config and grocerslist_popup_config
     * filters can change it. \z, not $, which would let a line break through.
     */
    private const SITE_KEY = '/^[A-Za-z0-9_-]{10,100}\z/';

    private string $provider;
    private string $siteKey;

    private function __construct(string $provider, string $siteKey)
    {
        $this->provider = $provider;
        $this->siteKey = $siteKey;
    }

    /**
     * The spam check a form's config asks for, or null for none.
     *
     * @param mixed $config
     */
    public static function forConfig($config): ?self
    {
        $protection = is_array($config) && isset($config['spamProtection']) && is_array($config['spamProtection'])
            ? $config['spamProtection']
            : [];
        $gro = isset($protection['groManaged']) && is_array($protection['groManaged']) ? $protection['groManaged'] : [];
        $siteKey = $gro['siteKey'] ?? null;

        return ($protection['enabled'] ?? null) === true && is_string($siteKey) && preg_match(self::SITE_KEY, $siteKey) === 1
            ? new self(self::PROVIDER_GRO, $siteKey)
            : null;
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
     * The <form>'s attributes the view script reads, each after a space.
     */
    public function formAttributes(): string
    {
        return ' data-gl-captcha="' . esc_attr($this->provider) . '"'
            . ' data-gl-captcha-key="' . esc_attr($this->siteKey) . '"';
    }

    /**
     * What Google asks of a page that hides reCAPTCHA's badge, as the view
     * script does with a badge its own load put there: the text it gives,
     * and no links. Since 2026-04-02 Google processes reCAPTCHA's data for
     * its customer, GRO, and asks sites to drop the references to its own
     * Privacy Policy and Terms the notice used to carry (docs/FORMS.md →
     * Spam protection).
     */
    public function attribution(): string
    {
        return '<p class="gl-form__legal">' . esc_html__('This site is protected by reCAPTCHA.', 'grocers-list') . '</p>';
    }

    /**
     * What GRO's submit payload carries for the check: its provider, and the
     * visitor's token unless they sent none ('').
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
