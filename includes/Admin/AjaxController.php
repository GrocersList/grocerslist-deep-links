<?php

namespace GrocersList\Admin;

use GrocersList\Blocks\FormCaptcha;
use GrocersList\Jobs\MigrationVisitor;
use GrocersList\Service\ApiClient;
use GrocersList\Service\CaptchaVerifier;
use GrocersList\Service\ContentPublisher;
use GrocersList\Service\CreatorSettingsFetcher;
use GrocersList\Service\FormConfigCache;
use GrocersList\Service\UrlMappingService;
use GrocersList\Settings\PluginSettings;
use GrocersList\Support\PageCachePurger;

class AjaxController
{
    /**
     * The spam-protection settings' fields, by own provider: its site key,
     * its secret key (sent only to replace it) and the box that removes the
     * saved one.
     */
    private const CAPTCHA_FIELDS = [
        PluginSettings::CAPTCHA_RECAPTCHA_V3 => [
            'site'   => 'recaptchaV3SiteKey',
            'secret' => 'recaptchaV3SecretKey',
            'clear'  => 'clearRecaptchaV3SecretKey',
        ],
        PluginSettings::CAPTCHA_TURNSTILE => [
            'site'   => 'turnstileSiteKey',
            'secret' => 'turnstileSecretKey',
            'clear'  => 'clearTurnstileSecretKey',
        ],
    ];

    private const MIN_SCORE_FIELD = 'recaptchaV3MinScore';

    /** Each own provider by the company that runs it, for the section's lines. */
    private const CAPTCHA_COMPANIES = [
        PluginSettings::CAPTCHA_RECAPTCHA_V3 => 'Google',
        PluginSettings::CAPTCHA_TURNSTILE    => 'Cloudflare',
    ];

    private CreatorSettingsFetcher $creatorSettingsFetcher;
    private SalesPage $salesPage;
    private ContentPublisher $contentPublisher;
    private FormConfigCache $forms;
    private PageCachePurger $purger;
    private CaptchaVerifier $captchaVerifier;

    public function __construct(
        CreatorSettingsFetcher $creatorSettingsFetcher,
        SalesPage $salesPage,
        ?ContentPublisher $contentPublisher = null,
        ?FormConfigCache $forms = null,
        ?PageCachePurger $purger = null,
        ?CaptchaVerifier $captchaVerifier = null
    ) {
        $this->creatorSettingsFetcher = $creatorSettingsFetcher;
        $this->salesPage = $salesPage;
        $this->contentPublisher = $contentPublisher ?? new ContentPublisher();
        $this->forms = $forms ?? new FormConfigCache();
        $this->purger = $purger ?? new PageCachePurger();
        $this->captchaVerifier = $captchaVerifier ?? new CaptchaVerifier();
    }

    public function register(): void
    {
        $actions = [
            'grocers_list_get_state' => 'getState',
            'grocers_list_update_api_key' => 'updateApiKey',
            'grocers_list_update_use_linksta_links' => 'updateUseLinkstaLinks',
            'grocers_list_update_content_sync' => 'updateContentSync',
            'grocers_list_clear_cache' => 'clearCache',
            'grocers_list_clear_settings' => 'clearSettings',
            'grocers_list_get_migration_status' => 'getMigrationStatus',
            'grocers_list_get_link_count_info' => 'getLinkCountInfo',
            'grocers_list_trigger_migrate' => 'triggerMigrate',
            'grocers_list_update_memberships_enabled' => 'updateMembershipsEnabled',
            'grocers_list_get_sales_page_state' => 'getSalesPageState',
            'grocers_list_create_sales_page' => 'createSalesPage',
            'grocers_list_regenerate_sales_page' => 'regenerateSalesPage',
            'grocers_list_add_sales_page_to_menu' => 'addSalesPageToMenu',
            'grocers_list_update_sales_page_menu_item_label' => 'updateSalesPageMenuItemLabel',
            'grocers_list_remove_sales_page_from_menu' => 'removeSalesPageFromMenu',
            'grocers_list_remove_sales_page' => 'removeSalesPage',
            'grocers_list_get_form_spam_protection' => 'getFormSpamProtection',
            'grocers_list_update_form_spam_protection' => 'updateFormSpamProtection',
            'grocers_list_get_spam_protection_settings' => 'getSpamProtectionSettings',
            'grocers_list_update_spam_protection_settings' => 'updateSpamProtectionSettings',
        ];

        foreach ($actions as $hook => $method) {
            add_action("wp_ajax_{$hook}", [$this, $method]);
        }
    }

    public function clearSettings(): void
    {
        check_ajax_referer('grocers_list_clear_settings', 'security');

        $this->checkPermission('grocers_list_clear_settings');

        $wasSending = PluginSettings::getContentSyncEnabled() && PluginSettings::getApiKey() !== '';
        $ownCheck = self::ownCaptcha();
        PluginSettings::reset();

        // The forms printed the creator's own check, which the reset took out.
        if ($ownCheck !== '') {
            $this->purger->purgeAll('', true);
        }

        // With no key nothing goes to GRO: what changes meanwhile reaches it
        // by the hourly sync's catch-up once a key is saved again.
        if ($wasSending) {
            ContentPublisher::noteSendingStopped();
        }

        // remove all mappings (effectively undo-ing migration):
        UrlMappingService::reset_mappings();

        // clear creator-settings cached value
        $this->creatorSettingsFetcher->deleteCreatorSettingsTransient();

        wp_send_json_success(['message' => 'All settings cleared']);
    }

    public function clearCache(): void
    {
        check_ajax_referer('grocers_list_clear_cache', 'security');

        $this->checkPermission('grocers_list_clear_cache');

        $this->creatorSettingsFetcher->deleteCreatorSettingsTransient();

        wp_send_json_success(['message' => 'Cache cleared']);
    }


    public function getState(): void
    {
        check_ajax_referer('grocers_list_get_state', 'security');

        $this->checkPermission('grocers_list_get_state');

        wp_send_json_success([
            'apiKey' => PluginSettings::getApiKey(),
            'useLinkstaLinks' => PluginSettings::isUseLinkstaLinksEnabled(),
        ]);
    }

    public function updateApiKey(): void
    {
        check_ajax_referer('grocers_list_update_api_key', 'security');

        $this->checkPermission('grocers_list_update_api_key');
        $apiKey = isset($_POST['apiKey']) ? sanitize_text_field(wp_unslash($_POST['apiKey'])) : '';

        if (strlen($apiKey) < 10) {
            wp_send_json_error(['error' => 'API key too short'], 400);
        }

        if (!ApiClient::validateApiKey($apiKey)) {
            wp_send_json_error(['error' => 'Invalid API key'], 400);
        }

        PluginSettings::setApiKey($apiKey);

        // API key change may indicate new Creator, clear creator-settings cached value
        $this->creatorSettingsFetcher->deleteCreatorSettingsTransient();

        // ...whose GRO account gets the site's newest posts for its Digests,
        // from this request: admin_init ran before the key was saved. Saved
        // after the settings were cleared, the hourly sync's catch-up runs
        // soon too, as when sending is turned back on.
        ContentPublisher::resetBackfill();
        $this->contentPublisher->maybeScheduleBackfill();
        if (ContentPublisher::catchUpDue()) {
            ContentPublisher::syncSoon();
        }

        wp_send_json_success(['message' => 'API key updated']);
    }

    public function updateUseLinkstaLinks(): void
    {
        check_ajax_referer('grocers_list_update_use_linksta_links', 'security');

        $this->checkPermission('grocers_list_update_use_linksta_links');
        $enabled = isset($_POST['useLinkstaLinks'])
            && sanitize_text_field(wp_unslash($_POST['useLinkstaLinks'])) === '1';
        PluginSettings::setUseLinkstaLinks($enabled);
        wp_send_json_success(['message' => 'Use Linksta Links setting updated']);
    }

    public function updateContentSync(): void
    {
        check_ajax_referer('grocers_list_update_content_sync', 'security');

        $this->checkPermission('grocers_list_update_content_sync');

        $enabled = isset($_POST['enabled']) ? sanitize_text_field(wp_unslash($_POST['enabled'])) : '';

        if (!in_array($enabled, ['0', '1'], true)) {
            wp_send_json_error(['error' => 'Invalid enabled parameter - must be "0" or "1"'], 400);
            return;
        }

        $wasEnabled = PluginSettings::getContentSyncEnabled();
        PluginSettings::setContentSyncEnabled($enabled === '1');

        // What changed while it was off reaches GRO by the backfill, started
        // from this request (admin_init ran with sending off), and by the
        // hourly sync's catch-up, run soon.
        if ($enabled === '1' && !$wasEnabled) {
            ContentPublisher::resetBackfill();
            $this->contentPublisher->maybeScheduleBackfill();
            ContentPublisher::syncSoon();
        } elseif ($enabled === '0' && $wasEnabled) {
            ContentPublisher::noteSendingStopped();
        }

        wp_send_json_success(['enabled' => $enabled === '1', 'message' => 'Content sync setting updated']);
    }

    private function checkPermission(string $nonceAction): void
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['error' => 'Unauthorized'], 403);
        }
    }

    public function getMigrationStatus(): void
    {
        check_ajax_referer('grocers_list_get_migration_status', 'security');

        $this->checkPermission('grocers_list_get_migration_status');

        wp_send_json_success(MigrationVisitor::getStatus());
    }

    public function getLinkCountInfo(): void
    {
        check_ajax_referer('grocers_list_get_link_count_info', 'security');

        $this->checkPermission('grocers_list_get_link_count_info');

        $countInfo = UrlMappingService::get_link_count_info();
        wp_send_json_success($countInfo);
    }

    public function triggerMigrate(): void
    {
        check_ajax_referer('grocers_list_trigger_migrate', 'security');

        $this->checkPermission('grocers_list_trigger_migrate');

        $migrationInfo = MigrationVisitor::queueMigration();

        wp_send_json_success([
            'success' => true,
            'message' => 'Migration completed',
            'data' => $migrationInfo,
        ]);
    }

    public function updateMembershipsEnabled(): void
    {
        check_ajax_referer('grocers_list_update_memberships_enabled', 'security');

        $this->checkPermission('grocers_list_update_memberships_enabled');

        $enabled = isset($_POST['enabled']) ? sanitize_text_field(wp_unslash($_POST['enabled'])) : '';

        if (!in_array($enabled, ['0', '1'], true)) {
            wp_send_json_error(['error' => 'Invalid enabled parameter - must be "0" or "1"'], 400);
            return;
        }

        $api_key = PluginSettings::getApiKey();

        $response = ApiClient::updateMembershipsEnabled($api_key, $enabled);

        if (is_wp_error($response)) {
            wp_send_json_error(['error' => 'Failed to update memberships enabled setting. Please check your API Key or contact support for help.'], 500);
            return;
        }

        // clear creator-settings cached value, as "settings.memberships.enabled" is included in it
        $this->creatorSettingsFetcher->deleteCreatorSettingsTransient();

        wp_send_json_success(['data' => $enabled, 'message' => 'Memberships enabled setting updated']);
    }

    public function getSalesPageState(): void
    {
        check_ajax_referer('grocers_list_get_sales_page_state', 'security');
        $this->checkPermission('grocers_list_get_sales_page_state');

        wp_send_json_success($this->salesPage->getState());
    }

    public function createSalesPage(): void
    {
        check_ajax_referer('grocers_list_create_sales_page', 'security');
        $this->checkPermission('grocers_list_create_sales_page');

        $slug = isset($_POST['slug']) ? sanitize_title(wp_unslash($_POST['slug'])) : 'membership';

        $result = $this->salesPage->createPage($slug);
        if (isset($result['error'])) {
            wp_send_json_error(['error' => $result['error']], 500);
            return;
        }

        wp_send_json_success($this->salesPage->getState());
    }

    public function regenerateSalesPage(): void
    {
        check_ajax_referer('grocers_list_regenerate_sales_page', 'security');
        $this->checkPermission('grocers_list_regenerate_sales_page');

        $slug = isset($_POST['slug']) ? sanitize_title(wp_unslash($_POST['slug'])) : 'membership';

        $result = $this->salesPage->regeneratePage($slug);
        if (isset($result['error'])) {
            wp_send_json_error(['error' => $result['error']], 500);
            return;
        }

        wp_send_json_success($this->salesPage->getState());
    }

    public function addSalesPageToMenu(): void
    {
        check_ajax_referer('grocers_list_add_sales_page_to_menu', 'security');
        $this->checkPermission('grocers_list_add_sales_page_to_menu');

        $menuId = isset($_POST['menuId']) ? (int) wp_unslash($_POST['menuId']) : 0;
        $label = isset($_POST['label']) ? sanitize_text_field(wp_unslash($_POST['label'])) : 'Membership';

        $result = $this->salesPage->addToMenu($menuId, $label);
        if (isset($result['error'])) {
            wp_send_json_error(['error' => $result['error']], 400);
            return;
        }

        wp_send_json_success($this->salesPage->getState());
    }

    public function updateSalesPageMenuItemLabel(): void
    {
        check_ajax_referer('grocers_list_update_sales_page_menu_item_label', 'security');
        $this->checkPermission('grocers_list_update_sales_page_menu_item_label');

        $label = isset($_POST['label']) ? sanitize_text_field(wp_unslash($_POST['label'])) : '';

        $result = $this->salesPage->updateMenuItemLabel($label);
        if (isset($result['error'])) {
            wp_send_json_error(['error' => $result['error']], 400);
            return;
        }

        wp_send_json_success($this->salesPage->getState());
    }

    public function removeSalesPageFromMenu(): void
    {
        check_ajax_referer('grocers_list_remove_sales_page_from_menu', 'security');
        $this->checkPermission('grocers_list_remove_sales_page_from_menu');

        $this->salesPage->removeFromMenu();
        wp_send_json_success($this->salesPage->getState());
    }

    public function removeSalesPage(): void
    {
        check_ajax_referer('grocers_list_remove_sales_page', 'security');
        $this->checkPermission('grocers_list_remove_sales_page');

        $this->salesPage->removePage();
        wp_send_json_success($this->salesPage->getState());
    }

    /**
     * The creator's spam-protection switch, which GRO keeps: { available:
     * true, enabled }, or { available: false, reason } when GRO cannot say
     * (spamProtectionProblem()).
     */
    public function getFormSpamProtection(): void
    {
        check_ajax_referer('grocers_list_get_form_spam_protection', 'security');
        $this->checkPermission('grocers_list_get_form_spam_protection');

        $enabled = ApiClient::getFormSpamProtection(PluginSettings::getApiKey());
        if (is_wp_error($enabled)) {
            wp_send_json_success(['available' => false, 'reason' => self::spamProtectionProblem($enabled)]);
            return;
        }

        wp_send_json_success(['available' => true, 'enabled' => $enabled]);
    }

    public function updateFormSpamProtection(): void
    {
        check_ajax_referer('grocers_list_update_form_spam_protection', 'security');
        $this->checkPermission('grocers_list_update_form_spam_protection');

        $enabled = isset($_POST['enabled']) ? sanitize_text_field(wp_unslash($_POST['enabled'])) : '';

        if (!in_array($enabled, ['0', '1'], true)) {
            wp_send_json_error(['error' => 'Invalid enabled parameter - must be "0" or "1"'], 400);
            return;
        }

        $answer = ApiClient::updateFormSpamProtection(PluginSettings::getApiKey(), $enabled === '1');
        if (is_wp_error($answer)) {
            $reason = self::spamProtectionProblem($answer);
            $statuses = ['not_connected' => 400, 'unavailable' => 404];
            wp_send_json_error([
                'error'     => __('GRO could not change spam protection. Please try again.', 'grocers-list'),
                'available' => false,
                'reason'    => $reason,
            ], $statuses[$reason] ?? 502);
            return;
        }

        // Every form's config carries the switch: each is read again now,
        // as GRO's hints will read it, so the next page view renders it, and
        // the page cache is purged once if any changed.
        $this->forms->invalidateAll();

        wp_send_json_success(['available' => true, 'enabled' => $answer]);
    }

    public function getSpamProtectionSettings(): void
    {
        check_ajax_referer('grocers_list_get_spam_protection_settings', 'security');
        $this->checkPermission('grocers_list_get_spam_protection_settings');

        wp_send_json_success(self::spamProtectionSettings());
    }

    /**
     * Saves the provider, the own providers' keys and reCAPTCHA v3's
     * minimum score. A field left out keeps what is saved; a site key sent
     * empty is removed, a secret key only by its clear box (an empty one
     * keeps the saved key, which the page never has). Nothing is saved
     * unless every field is valid.
     */
    public function updateSpamProtectionSettings(): void
    {
        check_ajax_referer('grocers_list_update_spam_protection_settings', 'security');
        $this->checkPermission('grocers_list_update_spam_protection_settings');

        $names = [self::MIN_SCORE_FIELD, 'provider'];
        foreach (self::CAPTCHA_FIELDS as $fields) {
            $names = array_merge($names, array_values($fields));
        }
        foreach ($names as $name) {
            if (isset($_POST[$name]) && !is_string($_POST[$name])) {
                wp_send_json_error(['error' => __('Invalid request.', 'grocers-list')], 400);
                return;
            }
        }

        $errors = [];

        $provider = self::posted('provider');
        if (!in_array($provider, PluginSettings::CAPTCHA_PROVIDERS, true)) {
            $errors[] = [
                'field'   => 'provider',
                'message' => __('Choose GRO, Google reCAPTCHA v3 or Cloudflare Turnstile.', 'grocers-list'),
            ];
        }

        $keys = [];
        foreach (self::CAPTCHA_FIELDS as $own => $fields) {
            $site = self::posted($fields['site']);
            if ($site !== null && $site !== '' && !FormCaptcha::isKey($site)) {
                $errors[] = [
                    'field'   => $fields['site'],
                    'message' => __('A site key is 10 to 100 letters, digits, dashes (-) or underscores (_).', 'grocers-list'),
                ];
            }

            $secret = self::posted($fields['secret']);
            if ($secret !== null && $secret !== '' && !FormCaptcha::isKey($secret)) {
                $errors[] = [
                    'field'   => $fields['secret'],
                    'message' => __('A secret key is 10 to 100 letters, digits, dashes (-) or underscores (_).', 'grocers-list'),
                ];
            }

            $keys[$own] = ['site' => $site, 'secret' => $secret, 'clear' => self::posted($fields['clear']) === '1'];
        }

        // Refused past 0 to 1 rather than held to it: a "7" typed for 0.7
        // would be saved as 1.00, which no token reaches on a key Google
        // scores 0.1 to 0.9, and every signup would be refused unseen.
        $score = self::posted(self::MIN_SCORE_FIELD);
        if ($score !== null && (!is_numeric($score) || (float) $score < 0 || (float) $score > 1)) {
            $errors[] = [
                'field'   => self::MIN_SCORE_FIELD,
                'message' => __('Enter a minimum score from 0.0 to 1.0.', 'grocers-list'),
            ];
        }

        if ($errors) {
            wp_send_json_error([
                'error'  => __('Some spam protection settings need fixing.', 'grocers-list'),
                'errors' => $errors,
            ], 400);
            return;
        }

        // A secret key typed in goes to its provider before it is saved, so a
        // mistyped one is refused here rather than met by the first signup.
        // What the provider could not judge is saved with a note; a key it
        // refuses later still lets signups through (CaptchaVerifier).
        $notes = [];
        foreach ($keys as $own => $key) {
            if ($key['secret'] === null || $key['secret'] === '') {
                continue;
            }

            $company = self::CAPTCHA_COMPANIES[$own];
            $checked = $this->captchaVerifier->checkSecret($own, $key['secret']);
            if ($checked === CaptchaVerifier::SECRET_REFUSED) {
                $errors[] = [
                    'field'   => self::CAPTCHA_FIELDS[$own]['secret'],
                    /* translators: %s: Google or Cloudflare. */
                    'message' => sprintf(__('%s did not accept this secret key. Copy the secret key that goes with the site key above.', 'grocers-list'), $company),
                ];
            } elseif ($checked === CaptchaVerifier::SECRET_UNCHECKED) {
                $notes[] = $own === PluginSettings::CAPTCHA_RECAPTCHA_V3
                    ? __('Google checks a secret key only with a token from a visitor, so this one is checked at the next signup. If Google does not accept it, this section says so, and signups go through without the check until you fix it.', 'grocers-list')
                    /* translators: %s: Cloudflare. */
                    : sprintf(__('%s could not be reached to check the secret key, so it was saved unchecked. If it is wrong, this section says so after the next signup.', 'grocers-list'), $company);
            }
        }

        if ($errors) {
            wp_send_json_error([
                'error'  => __('Some spam protection settings need fixing.', 'grocers-list'),
                'errors' => $errors,
            ], 400);
            return;
        }

        $before = self::ownCaptcha();

        PluginSettings::setCaptchaProvider($provider);
        foreach ($keys as $own => $key) {
            if ($key['site'] !== null) {
                PluginSettings::setCaptchaSiteKey($own, $key['site']);
            }
            if ($key['clear']) {
                PluginSettings::setCaptchaSecretKey($own, '');
            }
            if ($key['secret'] !== null && $key['secret'] !== '') {
                PluginSettings::setCaptchaSecretKey($own, $key['secret']);
            }
        }
        if ($score !== null) {
            PluginSettings::setRecaptchaMinScore((float) $score);
        }

        // A form prints its check's provider and site key: pages cached with
        // the old ones are purged (forced past the purger's debounce, so a
        // second save straight after still lands), and the hook it fires
        // clears a gate's cached reveal, which holds a form too. A change
        // that prints nothing new (a secret replaced, the score) purges
        // nothing.
        if ($before !== self::ownCaptcha()) {
            $this->purger->purgeAll('', true);
        }

        $saved = self::spamProtectionSettings();
        if ($notes) {
            $saved['notes'] = $notes;
        }

        wp_send_json_success($saved);
    }

    /**
     * The settings as the settings page shows them: whether a secret key is
     * saved, never the key. For the creator's own check in use, until a token
     * passes or a key changes (null for none): problem, what it last ran
     * into, letting a signup through unchecked (reason secret or unavailable,
     * at a Unix time); report, a site key a visitor's browser says its
     * provider refused, which refuses every signup (the provider's code,
     * when it was written and the section's line for it).
     *
     * @return array<string, mixed>
     */
    private static function spamProtectionSettings(): array
    {
        $own = FormCaptcha::forConfig([]);
        $settings = ['provider' => PluginSettings::getCaptchaProvider(), 'usesOwnKeys' => $own !== null];

        foreach ([PluginSettings::CAPTCHA_RECAPTCHA_V3 => 'recaptchaV3', PluginSettings::CAPTCHA_TURNSTILE => 'turnstile'] as $provider => $name) {
            $settings[$name] = [
                'siteKey'      => PluginSettings::getCaptchaSiteKey($provider),
                'hasSecretKey' => FormCaptcha::isKey(PluginSettings::getCaptchaSecretKey($provider)),
            ];
        }
        $settings['recaptchaV3']['minScore'] = PluginSettings::getRecaptchaMinScore();

        $status = $own !== null ? PluginSettings::getCaptchaStatus($own->provider()) : null;
        $settings['problem'] = $status !== null && $status['problem'] !== ''
            ? ['reason' => $status['problem'], 'at' => $status['problemAt']]
            : null;
        $settings['report'] = $own !== null && $status !== null && $status['reported'] !== ''
            ? [
                'code'    => $status['reported'],
                'at'      => $status['reportedAt'],
                'message' => self::reportLine($own->provider(), $status['reported']),
            ]
            : null;

        return $settings;
    }

    /**
     * The section's line for $code, which a visitor's browser says $provider
     * refused the site key with (PluginSettings::CAPTCHA_KEY_REFUSALS): what
     * the provider's docs say it means, and that every signup is refused.
     */
    private static function reportLine(string $provider, string $code): string
    {
        $meanings = [
            '110100' => __('the site key is not valid', 'grocers-list'),
            '110110' => __('Cloudflare has no widget with this site key', 'grocers-list'),
            '110200' => __('the widget does not list this site\'s hostname', 'grocers-list'),
            '400020' => __('the site key is not valid', 'grocers-list'),
            '400021' => __('the site key is for another region than Cloudflare\'s script', 'grocers-list'),
            '400070' => __('the site key is disabled', 'grocers-list'),
        ];

        return sprintf(
            /* translators: 1: Cloudflare, 2: its error code, 3: what the code means. */
            __('A visitor\'s browser could not get a check from %1$s with your site key (error %2$s: %3$s). Signups are refused until this is fixed. This clears at the next signup that passes the check.', 'grocers-list'),
            self::CAPTCHA_COMPANIES[$provider] ?? $provider,
            $code,
            $meanings[$code] ?? __('a problem with the site key', 'grocers-list')
        );
    }

    /**
     * The creator's own check as forms print it, "provider:siteKey", or ''
     * when forms get GRO's or none: FormCaptcha's rule for a config that
     * leaves the choice to the site.
     */
    private static function ownCaptcha(): string
    {
        $captcha = FormCaptcha::forConfig([]);

        return $captcha !== null ? $captcha->provider() . ':' . $captcha->siteKey() : '';
    }

    /**
     * Why GRO gave no switch: not_connected (no key, or GRO refused it),
     * unavailable (404, a GRO without the switch, ApiClient's for its web
     * app's page too; 403, not on the account) or unreachable (anything
     * else).
     */
    private static function spamProtectionProblem(\WP_Error $error): string
    {
        $data = $error->get_error_data();
        $status = is_array($data) && isset($data['status']) ? (int) $data['status'] : 0;

        if ($error->get_error_code() === 'invalid_api_key' || $status === 401) {
            return 'not_connected';
        }

        return $status === 403 || $status === 404 ? 'unavailable' : 'unreachable';
    }

    /**
     * A field of the request, trimmed and sanitized; null when it was not
     * sent. Only for fields already known to be strings.
     */
    private static function posted(string $name): ?string
    {
        return isset($_POST[$name]) ? trim(sanitize_text_field(wp_unslash($_POST[$name]))) : null;
    }
}
