<?php

namespace GrocersList\Settings;

use GrocersList\Jobs\MigrationVisitor;
use GrocersList\Support\Logger;

class PluginSettings {
    private const PREFIX = 'grocerslist_';
    private const OLD_PREFIX = 'grocers_list_';

    private const KEY_API = 'api_key';
    private const KEY_LINKSTA = 'use_linksta_links';
    private const KEY_CONTENT_SYNC = 'content_sync_enabled';
    private const KEY_CONTENT_LAST_SYNC = 'content_last_sync_at';
    private const KEY_CAPTCHA_PROVIDER = 'captcha_provider';
    private const KEY_RECAPTCHA_MIN_SCORE = 'captcha_recaptcha_v3_min_score';

    /**
     * What the creator's own check last met with (getCaptchaStatus()). An
     * array, so not among all_keys(), whose prefix migration reads each
     * option as text: reset() deletes it itself.
     */
    private const KEY_CAPTCHA_STATUS = 'captcha_status';

    /** The provider refused the saved secret key (CaptchaVerifier::MISCONFIGURED). */
    public const CAPTCHA_PROBLEM_SECRET = 'secret';
    /** The provider could not be asked, or failed itself (CaptchaVerifier::UNREACHABLE). */
    public const CAPTCHA_PROBLEM_UNAVAILABLE = 'unavailable';

    /** Seconds the same problem is not written again in: an outage costs a busy site a write a minute, not one a signup. */
    private const CAPTCHA_PROBLEM_QUIET = 60;
    /** Seconds another pass is not written in: one pass is all getCaptchaStatus() needs. */
    private const CAPTCHA_PASS_QUIET = 3600;
    /** Seconds no other report from a visitor's browser is written in, whatever it says: anyone can send one. */
    private const CAPTCHA_REPORT_QUIET = 600;

    /**
     * The codes a provider refuses a site key in the visitor's browser with,
     * which the view script reports and the settings page shows
     * (noteCaptchaReport()): Cloudflare's client-side errors for a site key
     * that is invalid (110100, 400020), unknown (110110), for another region
     * than its script (400021) or disabled (400070), and for a host the
     * widget does not list (110200). Each is the creator's to fix and comes
     * the same to every visitor; a timeout, a failed challenge or a blocked
     * script is one visitor's, and is not here.
     */
    public const CAPTCHA_KEY_REFUSALS = [
        self::CAPTCHA_TURNSTILE => ['110100', '110110', '110200', '400020', '400021', '400070'],
    ];

    /**
     * The spam check a GRO form gets (Blocks\FormCaptcha): GRO's own, which
     * needs nothing here, or one the creator brings keys for.
     */
    public const CAPTCHA_GRO = 'gro';
    public const CAPTCHA_RECAPTCHA_V3 = 'recaptcha_v3';
    public const CAPTCHA_TURNSTILE = 'turnstile';
    public const CAPTCHA_PROVIDERS = [self::CAPTCHA_GRO, self::CAPTCHA_RECAPTCHA_V3, self::CAPTCHA_TURNSTILE];

    public const RECAPTCHA_DEFAULT_MIN_SCORE = 0.5;

    /**
     * Each own provider's keys. The secret key never leaves the server: it
     * is read only to verify a token with its provider (Service\CaptchaVerifier).
     */
    private const CAPTCHA_KEYS = [
        self::CAPTCHA_RECAPTCHA_V3 => ['site' => 'captcha_recaptcha_v3_site_key', 'secret' => 'captcha_recaptcha_v3_secret_key'],
        self::CAPTCHA_TURNSTILE    => ['site' => 'captcha_turnstile_site_key', 'secret' => 'captcha_turnstile_secret_key'],
    ];

    static function all_keys() {
        return [
            // settings:
            self::KEY_API,
            self::KEY_LINKSTA,
            self::KEY_CONTENT_SYNC,
            // content sync:
            self::KEY_CONTENT_LAST_SYNC,
            // spam protection:
            self::KEY_CAPTCHA_PROVIDER,
            self::CAPTCHA_KEYS[self::CAPTCHA_RECAPTCHA_V3]['site'],
            self::CAPTCHA_KEYS[self::CAPTCHA_RECAPTCHA_V3]['secret'],
            self::KEY_RECAPTCHA_MIN_SCORE,
            self::CAPTCHA_KEYS[self::CAPTCHA_TURNSTILE]['site'],
            self::CAPTCHA_KEYS[self::CAPTCHA_TURNSTILE]['secret'],
            // migration:
            'migration_migrated_posts',
            'migration_total_posts',
            'migration_last_started_at',
            'migration_last_completed_at',
            'migration_total_mappings',
            // sales page:
            'sales_page_id',
            'sales_page_menu_item_id',
        ];
    }

    // pass through to WP update_option, uses modern prefix
    static function update_option(string $key, $value): bool {
        return update_option(self::PREFIX . $key, $value);
    }

    // same as WP get_option, but will check legacy prefix and migrate if needed
    static function get_option(string $key, $default): string {
        // Check new key first, fall back to old key
        $val = (string) get_option(self::PREFIX . $key, $default);

        if (empty($val)) {
            $val = (string) get_option(self::OLD_PREFIX . $key, $default);

            // Migrate if found under old key
            if (!empty($val)) {
                self::migrateOption($key);
            }
        }

        return $val;
    }

    static function getApiKey(): string {
        return self::get_option(self::KEY_API, '');
    }

    static function setApiKey(string $key): bool {
        $sanitized = sanitize_text_field($key);
        return self::update_option(self::KEY_API, $sanitized);
    }

    static function isUseLinkstaLinksEnabled(): bool {
        return (bool) self::get_option(self::KEY_LINKSTA, null);
    }

    static function setUseLinkstaLinks(bool $enabled): bool {
        $boolVal = $enabled ? '1' : '0';
        return self::update_option(self::KEY_LINKSTA, $boolVal);
    }

    /**
     * Whether published posts go to GRO for Digests: on unless turned off.
     * Not read through get_option() above, which takes a stored '0' for no
     * value and answers the default.
     */
    static function getContentSyncEnabled(): bool {
        return (string) get_option(self::PREFIX . self::KEY_CONTENT_SYNC, '1') !== '0';
    }

    static function setContentSyncEnabled(bool $enabled): bool {
        return self::update_option(self::KEY_CONTENT_SYNC, $enabled ? '1' : '0');
    }

    /**
     * When GRO last accepted posts from the site, as a Unix time; 0 for never.
     */
    static function getContentLastSyncAt(): int {
        return (int) self::get_option(self::KEY_CONTENT_LAST_SYNC, '');
    }

    static function setContentLastSyncAt(int $time): bool {
        return self::update_option(self::KEY_CONTENT_LAST_SYNC, (string) $time);
    }

    /*
     * The spam-protection settings are read past get_option() above: no
     * release stored them under the old prefix, and its fallback would cost
     * every page with a form another lookup for each one left unset.
     */

    /**
     * The spam check the creator picked: CAPTCHA_GRO unless they saved
     * another.
     */
    static function getCaptchaProvider(): string {
        $provider = get_option(self::PREFIX . self::KEY_CAPTCHA_PROVIDER, self::CAPTCHA_GRO);

        return in_array($provider, self::CAPTCHA_PROVIDERS, true) ? $provider : self::CAPTCHA_GRO;
    }

    static function setCaptchaProvider(string $provider): bool {
        if (!in_array($provider, self::CAPTCHA_PROVIDERS, true)) {
            return false;
        }

        if ($provider !== self::getCaptchaProvider()) {
            self::clearCaptchaStatus();
        }

        return self::update_option(self::KEY_CAPTCHA_PROVIDER, $provider);
    }

    /**
     * An own provider's site key as saved; '' for none, and for CAPTCHA_GRO,
     * whose key is GRO's.
     */
    static function getCaptchaSiteKey(string $provider): string {
        return self::captchaKey($provider, 'site');
    }

    /**
     * An own provider's secret key as saved; '' for none. Only for verifying
     * a token server-side: never printed, sent to GRO, logged or answered.
     */
    static function getCaptchaSecretKey(string $provider): string {
        return self::captchaKey($provider, 'secret');
    }

    /** '' removes it. */
    static function setCaptchaSiteKey(string $provider, string $key): bool {
        return self::setCaptchaKey($provider, 'site', $key);
    }

    /** '' removes it. */
    static function setCaptchaSecretKey(string $provider, string $key): bool {
        return self::setCaptchaKey($provider, 'secret', $key);
    }

    /**
     * The lowest reCAPTCHA v3 score a submission passes with, 0 to 1. A
     * stored '0' is a score here, not the "no value" get_option() above
     * takes it for.
     */
    static function getRecaptchaMinScore(): float {
        $score = get_option(self::PREFIX . self::KEY_RECAPTCHA_MIN_SCORE, '');

        return is_numeric($score) ? self::clampScore((float) $score) : self::RECAPTCHA_DEFAULT_MIN_SCORE;
    }

    /**
     * Stored as text with a "." whatever the locale: PHP before 8.0 writes
     * a float as the locale does, "0,5" in some.
     */
    static function setRecaptchaMinScore(float $score): bool {
        return self::update_option(self::KEY_RECAPTCHA_MIN_SCORE, number_format(self::clampScore($score), 2, '.', ''));
    }

    /**
     * A score held to 0..1, to two places; a NaN is the default.
     */
    static function clampScore(float $score): float {
        return is_nan($score) ? self::RECAPTCHA_DEFAULT_MIN_SCORE : round(max(0.0, min(1.0, $score)), 2);
    }

    private static function captchaKey(string $provider, string $which): string {
        if (!isset(self::CAPTCHA_KEYS[$provider])) {
            return '';
        }

        $key = get_option(self::PREFIX . self::CAPTCHA_KEYS[$provider][$which], '');

        return is_string($key) ? $key : '';
    }

    private static function setCaptchaKey(string $provider, string $which, string $key): bool {
        if (!isset(self::CAPTCHA_KEYS[$provider])) {
            return false;
        }

        // What the provider made of the old key says nothing of the new one.
        if ($key !== self::captchaKey($provider, $which)) {
            self::clearCaptchaStatus();
        }

        return $key === ''
            ? delete_option(self::PREFIX . self::CAPTCHA_KEYS[$provider][$which])
            : self::update_option(self::CAPTCHA_KEYS[$provider][$which], $key);
    }

    /**
     * What the creator's own check with $provider has met with since its
     * provider or keys last changed, for the settings page and for
     * Service\CaptchaVerifier: passedAt, when a token last passed (0 for
     * none yet, at most an hour behind); problem, '' or a CAPTCHA_PROBLEM_*
     * the last verification ran into, at problemAt; reported, '' or the code
     * a visitor's browser last said the provider refused the site key with
     * (noteCaptchaReport()), and reportedAt, when a report was last written.
     * A token that passes clears the problem and the report.
     *
     * @return array{passedAt: int, problem: string, problemAt: int, reported: string, reportedAt: int}
     */
    static function getCaptchaStatus(string $provider): array {
        $status = get_option(self::PREFIX . self::KEY_CAPTCHA_STATUS, []);
        if (!is_array($status) || ($status['provider'] ?? null) !== $provider) {
            return ['passedAt' => 0, 'problem' => '', 'problemAt' => 0, 'reported' => '', 'reportedAt' => 0];
        }

        $problem = $status['problem'] ?? '';
        $reported = $status['reported'] ?? '';

        return [
            'passedAt'   => (int) ($status['passedAt'] ?? 0),
            'problem'    => in_array($problem, [self::CAPTCHA_PROBLEM_SECRET, self::CAPTCHA_PROBLEM_UNAVAILABLE], true) ? $problem : '',
            'problemAt'  => (int) ($status['problemAt'] ?? 0),
            'reported'   => in_array($reported, self::CAPTCHA_KEY_REFUSALS[$provider] ?? [], true) ? $reported : '',
            'reportedAt' => (int) ($status['reportedAt'] ?? 0),
        ];
    }

    /**
     * A token passed with $provider: the problem and the report, if any, are
     * over.
     */
    static function noteCaptchaPassed(string $provider): void {
        $status = self::getCaptchaStatus($provider);
        if ($status['problem'] === '' && $status['reported'] === '' && $status['passedAt'] > time() - self::CAPTCHA_PASS_QUIET) {
            return;
        }

        self::saveCaptchaStatus($provider, ['passedAt' => time(), 'problem' => '', 'problemAt' => 0, 'reported' => ''] + $status);
    }

    /**
     * A verification with $provider ran into $problem (a CAPTCHA_PROBLEM_*)
     * and the submission went on unchecked.
     */
    static function noteCaptchaProblem(string $provider, string $problem): void {
        $status = self::getCaptchaStatus($provider);
        if ($status['problem'] === $problem && $status['problemAt'] > time() - self::CAPTCHA_PROBLEM_QUIET) {
            return;
        }

        self::saveCaptchaStatus($provider, ['problem' => $problem, 'problemAt' => time()] + $status);
    }

    /**
     * A visitor's browser says $provider refused the site key in use with
     * $code, which the server cannot see for itself: the submission came
     * with no token. Only a code in CAPTCHA_KEY_REFUSALS is kept. Anyone can
     * send one, so it is written only when it says something new and at most
     * once in CAPTCHA_REPORT_QUIET, a pass leaving that wait as it was: a
     * forged report costs a line on the settings page, which a token that
     * passes or a change of key takes away, and never counts as a pass.
     */
    static function noteCaptchaReport(string $provider, string $code): void {
        if (!in_array($code, self::CAPTCHA_KEY_REFUSALS[$provider] ?? [], true)) {
            return;
        }

        $status = self::getCaptchaStatus($provider);
        if ($status['reported'] === $code || $status['reportedAt'] > time() - self::CAPTCHA_REPORT_QUIET) {
            return;
        }

        self::saveCaptchaStatus($provider, ['reported' => $code, 'reportedAt' => time()] + $status);
    }

    static function clearCaptchaStatus(): void {
        delete_option(self::PREFIX . self::KEY_CAPTCHA_STATUS);
    }

    /**
     * Not autoloaded: read only by a submission that verifies a token or
     * reports a refused key, and by the settings page.
     *
     * @param array{passedAt: int, problem: string, problemAt: int, reported: string, reportedAt: int} $status
     */
    private static function saveCaptchaStatus(string $provider, array $status): void {
        update_option(self::PREFIX . self::KEY_CAPTCHA_STATUS, ['provider' => $provider] + $status, false);
    }

    static function reset(): void {
        foreach (self::all_keys() as $key) {
            delete_option(self::PREFIX . $key);
            delete_option(self::OLD_PREFIX . $key);
        }
        self::clearCaptchaStatus();

        MigrationVisitor::reset();
    }

    /**
     * Migrate a single option from old to new prefix
     */
    static function migrateOption(string $key): void {
        $oldVal = (string) get_option(self::OLD_PREFIX . $key, null);
        $newVal = (string) get_option(self::PREFIX . $key, null);

        if ($newVal == null && $oldVal != null) {
            self::update_option($key, $oldVal);
            delete_option(self::OLD_PREFIX . $key);
        }
    }

    /**
     * Migrate all options from old to new prefix
     */
    static function migrateAllOptions(): void {
        foreach (self::all_keys() as $key) {
            self::migrateOption($key);
        }
        Logger::debug("PluginSettings::migrateAllOptions() completed");
    }
}
