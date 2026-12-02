<?php

namespace GrocersList\Service;

use GrocersList\Blocks\FormCaptcha;
use GrocersList\Settings\PluginSettings;
use GrocersList\Support\Logger;

/**
 * Checks a visitor's token for the creator's own spam check (reCAPTCHA v3 or
 * Turnstile, with keys saved in the plugin's settings) with its provider, from
 * this site: the submit route's side of FormCaptcha for a provider GRO does
 * not check (docs/FORMS.md → Spam protection). And a secret key the settings
 * page is saving, before it is saved (checkSecret()).
 *
 * The secret key goes to the provider and nowhere else; neither it nor the
 * token is ever logged. The visitor's IP is not sent.
 */
class CaptchaVerifier
{
    public const PASS = 'pass';
    public const FAIL = 'fail';

    /**
     * No answer to go on: the provider unreachable, failing itself
     * (Cloudflare's internal-error), or answering other than 200 without a
     * word on the token, or with what is not its JSON. The submission goes on
     * unchecked, as GRO lets one through when Google cannot be reached: an
     * outage must not stop every signup.
     */
    public const UNREACHABLE = 'unreachable';

    /**
     * The provider refused the saved secret key, not the token: mistyped,
     * another widget's or key's, or rotated since. Every visitor's token would
     * be refused alike, so the submission goes on unchecked as for an outage,
     * and the settings page says so (PluginSettings::getCaptchaStatus()).
     */
    public const MISCONFIGURED = 'misconfigured';

    /** checkSecret(): the provider took the secret key. */
    public const SECRET_ACCEPTED = 'accepted';
    /** checkSecret(): the provider refused the secret key. */
    public const SECRET_REFUSED = 'refused';
    /** checkSecret(): the provider could not say, or was not asked. */
    public const SECRET_UNCHECKED = 'unchecked';

    /** The action the view script asks every token for. */
    public const ACTION = 'form_submit';

    private const ENDPOINTS = [
        FormCaptcha::PROVIDER_RECAPTCHA_V3 => 'https://www.google.com/recaptcha/api/siteverify',
        FormCaptcha::PROVIDER_TURNSTILE    => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
    ];

    /** Both providers' answer for a secret key they refuse. */
    private const SECRET_ERRORS = ['missing-input-secret', 'invalid-input-secret'];

    /**
     * Google's for a token and a secret key of two different keys, as reported
     * (it is not in Google's list): the same as a secret key it refuses.
     */
    private const GOOGLE_KEY_ERRORS = ['invalid-keys'];

    /** Cloudflare failing itself, which it asks to be retried: no verdict. */
    private const OUTAGE_ERRORS = ['internal-error'];

    /** What both providers call a token they refuse. */
    private const TOKEN_ERRORS = ['missing-input-response', 'invalid-input-response', 'bad-request', 'timeout-or-duplicate'];

    /**
     * The response checkSecret() sends with a secret key: no provider's
     * token, so it can never pass.
     */
    private const PROBE_TOKEN = 'grocerslist-secret-key-check';

    private const TIMEOUT = 5;

    /**
     * @return string PASS, FAIL, UNREACHABLE or MISCONFIGURED.
     */
    public function verify(FormCaptcha $captcha, string $token): string
    {
        $provider = $captcha->provider();
        $endpoint = self::ENDPOINTS[$provider] ?? null;
        $secret = PluginSettings::getCaptchaSecretKey($provider);
        // A key cleared since the form was resolved, in this same request.
        if ($endpoint === null || !FormCaptcha::isKey($secret)) {
            Logger::debug('CaptchaVerifier: no secret key saved for ' . $provider . '; forwarding without a captcha');

            return self::UNREACHABLE;
        }

        [$status, $answer] = self::ask($endpoint, $secret, $token);
        $codes = $answer !== null ? self::errorCodes($answer) : [];

        if ($answer === null || array_intersect($codes, self::OUTAGE_ERRORS)) {
            Logger::debug('CaptchaVerifier: ' . $provider . ' answered ' . ($status > 0 ? $status : 'nothing')
                . ($answer === null && $status > 0 ? ' without its JSON' : self::listed($codes))
                . '; forwarding without a captcha');
            PluginSettings::noteCaptchaProblem($provider, PluginSettings::CAPTCHA_PROBLEM_UNAVAILABLE);

            return self::UNREACHABLE;
        }

        if (self::refusedSecret($provider, $codes)) {
            Logger::debug('CaptchaVerifier: ' . $provider . ' refused the saved secret key' . self::listed($codes)
                . '; forwarding without a captcha');
            PluginSettings::noteCaptchaProblem($provider, PluginSettings::CAPTCHA_PROBLEM_SECRET);

            return self::MISCONFIGURED;
        }

        // Another status is a verdict only when it says what is wrong with the
        // token, as Cloudflare's 400 for a secret key does with the key.
        $verdicts = array_merge(self::TOKEN_ERRORS, self::SECRET_ERRORS, self::GOOGLE_KEY_ERRORS);
        if ($status !== 200 && ($answer['success'] === true || !array_intersect($codes, $verdicts))) {
            Logger::debug('CaptchaVerifier: ' . $provider . ' answered ' . $status . self::listed($codes)
                . '; forwarding without a captcha');
            PluginSettings::noteCaptchaProblem($provider, PluginSettings::CAPTCHA_PROBLEM_UNAVAILABLE);

            return self::UNREACHABLE;
        }

        $refused = self::refusal($captcha, $answer, $codes);
        if ($refused !== null) {
            Logger::debug('CaptchaVerifier: ' . $provider . ' did not pass the token (' . $refused . ')');

            return self::FAIL;
        }

        PluginSettings::noteCaptchaPassed($provider);

        return self::PASS;
    }

    /**
     * Whether $provider takes $secret, asked before the settings page saves
     * it: a siteverify call with a token no provider made.
     *
     * Cloudflare checks the secret key before the token (a made-up key is
     * invalid-input-secret, with a 400, whatever the token): any other
     * verdict, with a 200, is the key taken, its test keys included. Google
     * checks the token first (a made-up one is invalid-input-response
     * whatever the key): only its refusal of the key counts, and anything
     * else leaves the key unchecked until a visitor's token reaches it
     * (verify(), MISCONFIGURED). Unreachable is unchecked too. Never logs the
     * key.
     *
     * @return string SECRET_ACCEPTED, SECRET_REFUSED or SECRET_UNCHECKED.
     */
    public function checkSecret(string $provider, string $secret): string
    {
        $endpoint = self::ENDPOINTS[$provider] ?? null;
        if ($endpoint === null || !FormCaptcha::isKey($secret)) {
            return self::SECRET_UNCHECKED;
        }

        [$status, $answer] = self::ask($endpoint, $secret, self::PROBE_TOKEN);
        $codes = $answer !== null ? self::errorCodes($answer) : [];

        if ($answer !== null && array_intersect($codes, self::SECRET_ERRORS)) {
            Logger::debug('CaptchaVerifier: ' . $provider . ' refused a secret key being saved' . self::listed($codes));

            return self::SECRET_REFUSED;
        }

        if ($answer === null || $status !== 200 || array_intersect($codes, self::OUTAGE_ERRORS)
            || $provider !== FormCaptcha::PROVIDER_TURNSTILE) {
            Logger::debug('CaptchaVerifier: could not check a ' . $provider . ' secret key being saved ('
                . ($status > 0 ? $status : 'no answer') . self::listed($codes) . ')');

            return self::SECRET_UNCHECKED;
        }

        return self::SECRET_ACCEPTED;
    }

    /**
     * Posts $secret and $response to $endpoint.
     *
     * @return array{0: int, 1: array<string, mixed>|null} The HTTP status (0
     *         for none) and the provider's JSON answer, null when it is not
     *         one: an object with a boolean success. Read whatever the
     *         status, since Cloudflare answers a refused secret key with a
     *         400 and its JSON.
     */
    private static function ask(string $endpoint, string $secret, string $response): array
    {
        $answer = wp_remote_post($endpoint, [
            'timeout' => self::TIMEOUT,
            'body'    => ['secret' => $secret, 'response' => $response],
        ]);

        if (is_wp_error($answer)) {
            return [0, null];
        }

        $status = (int) wp_remote_retrieve_response_code($answer);
        $json = json_decode((string) wp_remote_retrieve_body($answer), true);

        return [$status, is_array($json) && is_bool($json['success'] ?? null) ? $json : null];
    }

    /**
     * Whether $codes refuse the saved secret key, not the token.
     *
     * Cloudflare reads the key first, so its refusal of the key never comes
     * from the token. Google reads the token first: its refusal of the key
     * comes with a token it could read, which may have been made with
     * anyone's key, a page of their own included. That is taken as the saved
     * key's fault only while no token has passed with it; once one has, the
     * key is proven and the token is refused (FAIL), so a token from another
     * key can never let a submission through unchecked.
     *
     * @param array<int, string> $codes
     */
    private static function refusedSecret(string $provider, array $codes): bool
    {
        if ($provider === FormCaptcha::PROVIDER_TURNSTILE) {
            return (bool) array_intersect($codes, self::SECRET_ERRORS);
        }

        return (bool) array_intersect($codes, array_merge(self::SECRET_ERRORS, self::GOOGLE_KEY_ERRORS))
            && PluginSettings::getCaptchaStatus($provider)['passedAt'] === 0;
    }

    /**
     * Why $answer does not pass, in a few words for the debug log, else null.
     *
     * @param array<string, mixed> $answer The provider's decoded answer.
     * @param array<int, string> $codes Its error codes (errorCodes()).
     */
    private static function refusal(FormCaptcha $captcha, array $answer, array $codes): ?string
    {
        if ($answer['success'] !== true) {
            return 'success false' . ($codes ? ': ' . implode(', ', $codes) : '');
        }

        if (!self::sameHost($answer['hostname'] ?? null)) {
            return 'made on another host';
        }

        $action = $answer['action'] ?? null;

        if ($captcha->provider() === FormCaptcha::PROVIDER_TURNSTILE) {
            // Only when it names one: Cloudflare leaves it empty for a widget
            // rendered without one.
            return $action === null || $action === '' || $action === self::ACTION ? null : 'another action';
        }

        if ($action !== self::ACTION) {
            return 'another action';
        }

        $score = $answer['score'] ?? null;
        if (!is_int($score) && !is_float($score)) {
            return 'no score';
        }

        return $score >= PluginSettings::getRecaptchaMinScore() ? null : 'score under the minimum';
    }

    /**
     * Whether $hostname, as the provider saw the token made, is this site's:
     * the host of home_url(), whatever the case, a port, one trailing dot or
     * one leading "www.", and in punycode, as GRO compares hosts for its own
     * check.
     *
     * @param mixed $hostname
     */
    private static function sameHost($hostname): bool
    {
        $home = wp_parse_url(home_url());
        $site = is_array($home) && isset($home['host']) && is_string($home['host']) ? self::bareHost($home['host']) : '';

        return $site !== '' && is_string($hostname) && self::bareHost($hostname) === $site;
    }

    private static function bareHost(string $host): string
    {
        $host = (string) preg_replace('/:\d+\z/', '', trim($host));
        if (substr($host, -1) === '.') {
            $host = (string) substr($host, 0, -1);
        }
        $host = strtolower(self::ascii($host));

        return strpos($host, 'www.') === 0 ? (string) substr($host, 4) : $host;
    }

    /**
     * $host in punycode, as a browser and so a provider gives it, when it has
     * other than ASCII in it (a home_url() saved as bücher.example): by PHP's
     * intl where the server has it, else by WordPress's own encoder (WP 4.6+);
     * unchanged without either.
     */
    private static function ascii(string $host): string
    {
        if (preg_match('/[^\x00-\x7F]/', $host) !== 1) {
            return $host;
        }

        if (function_exists('idn_to_ascii')) {
            $ascii = defined('INTL_IDNA_VARIANT_UTS46')
                ? idn_to_ascii($host, defined('IDNA_DEFAULT') ? IDNA_DEFAULT : 0, INTL_IDNA_VARIANT_UTS46)
                : idn_to_ascii($host);
            if (is_string($ascii) && $ascii !== '') {
                return $ascii;
            }
        }

        // The old name only where the new is missing: WP 6.2+ warns on it.
        $encoder = class_exists('WpOrg\\Requests\\IdnaEncoder')
            ? 'WpOrg\\Requests\\IdnaEncoder'
            : (class_exists('Requests_IDNAEncoder') ? 'Requests_IDNAEncoder' : null);
        if ($encoder !== null) {
            try {
                return (string) call_user_func([$encoder, 'encode'], $host);
            } catch (\Throwable $e) {
                return $host;
            }
        }

        return $host;
    }

    /**
     * The provider's error codes: only ones shaped as Google's and
     * Cloudflare's are (invalid-input-secret, timeout-or-duplicate…), which
     * say what is wrong without the key, so the debug log can carry them.
     *
     * @param array<string, mixed> $answer
     * @return array<int, string>
     */
    private static function errorCodes(array $answer): array
    {
        $codes = [];
        foreach (isset($answer['error-codes']) && is_array($answer['error-codes']) ? $answer['error-codes'] : [] as $code) {
            if (is_string($code) && preg_match('/^[a-z0-9-]{1,64}\z/', $code) === 1) {
                $codes[] = $code;
            }
        }

        return $codes;
    }

    /**
     * @param array<int, string> $codes
     */
    private static function listed(array $codes): string
    {
        return $codes ? ' (' . implode(', ', $codes) . ')' : '';
    }
}
