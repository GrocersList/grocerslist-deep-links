<?php

namespace GrocersList;

use GrocersList\Admin\AjaxController;
use GrocersList\Admin\CategoryGating;
use GrocersList\Admin\PageGating;
use GrocersList\Admin\PostGating;
use GrocersList\Admin\SalesPage;
use GrocersList\Admin\SettingsPage;
use GrocersList\Blocks\ContentGateBlock;
use GrocersList\Blocks\FormBlock;
use GrocersList\Blocks\FormRenderer;
use GrocersList\Blocks\FormShortcodes;
use GrocersList\Blocks\GateCache;
use GrocersList\Blocks\GateContent;
use GrocersList\Blocks\GatedRecipeLinks;
use GrocersList\Blocks\GatedRecipeMetadata;
use GrocersList\Blocks\GateRegion;
use GrocersList\Blocks\PopupRenderer;
use GrocersList\Blocks\Stylesheets;
use GrocersList\Frontend\ClientScripts;
use GrocersList\Frontend\EmailVerificationPage;
use GrocersList\Frontend\PublicAjaxController;
use GrocersList\Frontend\ScriptOptimizers;
use GrocersList\Frontend\WprmPrintIntegration;
use GrocersList\Rest\FormsController;
use GrocersList\Rest\GateController;
use GrocersList\Service\ContentPublisher;
use GrocersList\Service\CreatorSettingsFetcher;
use GrocersList\Service\FormConfigCache;
use GrocersList\Service\MemberService;
use GrocersList\Service\LinkRewriter;
use GrocersList\Service\WpUserCleanupService;
use GrocersList\Support\ContentFilter;
use GrocersList\Support\ElevatedUserRemediation;
use GrocersList\Support\GateCookie;
use GrocersList\Support\Logger;
use GrocersList\Support\PluginVersionPurge;
use GrocersList\Support\PostPayload;
use GrocersList\Support\SalesPagePattern;
use GrocersList\Support\WprmRecipes;

class Plugin
{
    private static bool $registered = false;

    public function register(): void
    {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            Logger::enable();
        } else {
            Logger::disable();
        }

        if (self::$registered) {
            Logger::debug('GrocersList\\Plugin::register() skipped, already registered.');
            return;
        }

        // Run installer to check for database updates
        require_once __DIR__ . '/Database/Installer.php';
        Database\Installer::install();

        // Register the hook for async migration
        add_action('migration_visitor_run_async', ['\GrocersList\Jobs\MigrationVisitor', 'start']);

        $creatorSettingsFetcher = new CreatorSettingsFetcher();
        $memberService = new MemberService();

        $linkRewriter = new LinkRewriter();
        $linkRewriter->register();

        $salesPagePattern = new SalesPagePattern($creatorSettingsFetcher);
        $salesPage = new SalesPage($salesPagePattern);
        $salesPage->register();

        $wprmRecipes = new WprmRecipes();

        // Published posts to GRO for the creator's Digests: on save (deferred
        // to shutdown), the hourly grocerslist_content_sync, and a one-time
        // backfill, which the settings' AJAX handlers start too. Registered
        // below.
        $contentPublisher = new ContentPublisher(new PostPayload($wprmRecipes), $wprmRecipes);

        // One copy of GRO's form configs for the request: the forms, the
        // routes, and the settings page's spam-protection switch, which has
        // every form read again once GRO has it.
        $formConfigCache = new FormConfigCache();

        $ajaxController = new AjaxController($creatorSettingsFetcher, $salesPage, $contentPublisher, $formConfigCache);
        $ajaxController->register();

        $publicAjaxController = new PublicAjaxController();
        $publicAjaxController->register($creatorSettingsFetcher, $memberService);

        $emailVerificationPage = new EmailVerificationPage();
        $emailVerificationPage->register();

        // Hourly WP-Cron handler: poll GL server for churned followers and delete
        // (or dissociate) their WordPress users locally.
        $wpUserCleanupService = new WpUserCleanupService($creatorSettingsFetcher);
        add_action('grocerslist_wp_user_cleanup', [$wpUserCleanupService, 'run']);

        // Self-heal the cron schedule on every request. register_activation_hook
        // fires only on click-to-activate; auto-updates from earlier plugin
        // versions do NOT re-fire it, so existing installs that upgrade to this
        // version would otherwise never get the cleanup cron scheduled. Cheap
        // after the first schedule (wp_next_scheduled short-circuits).
        add_action('init', function () {
            if (!wp_next_scheduled('grocerslist_wp_user_cleanup')) {
                wp_schedule_event(time(), 'hourly', 'grocerslist_wp_user_cleanup');
            }
        });

        // UIs:
        $settingsPage = new SettingsPage($creatorSettingsFetcher);
        $settingsPage->register();

        $clientScripts = new ClientScripts($creatorSettingsFetcher, $memberService);
        $clientScripts->register();

        // Keeps the JS optimizers off the widget's script and the client bundle.
        $scriptOptimizers = new ScriptOptimizers($clientScripts);
        $scriptOptimizers->register();

        $wprmPrintIntegration = new WprmPrintIntegration($creatorSettingsFetcher, $clientScripts);
        $wprmPrintIntegration->register();

        $contentFilter = new ContentFilter($creatorSettingsFetcher);
        $contentFilter->register();

        // Register post, page, and category gating components
        $postGating = new PostGating();
        $postGating->register();

        $pageGating = new PageGating();
        $pageGating->register();

        $categoryGating = new CategoryGating();
        $categoryGating->register();

        // A server with no finish function cannot send the page before its
        // stale form configs are refreshed, so the refresh runs as a WP-Cron
        // event that carries the cache key (FormConfigCache::runDeferred()).
        add_action(FormConfigCache::REFRESH_HOOK, [$formConfigCache, 'refresh']);
        $formRenderer = new FormRenderer($formConfigCache, $wprmRecipes);

        $popupRenderer = new PopupRenderer($formConfigCache, $formRenderer, $wprmRecipes);
        $popupRenderer->register();

        // The forms' stylesheets print inline, in the head where the page
        // needs them by then (the popup's when it prints); this also tells
        // the CSS optimizers to leave them be.
        $stylesheets = new Stylesheets($popupRenderer);
        $stylesheets->register();

        $formBlock = new FormBlock($formRenderer);
        $formBlock->register();

        $formShortcodes = new FormShortcodes($formRenderer);
        $formShortcodes->register();

        $gateCookie = new GateCookie();
        // The one GateContent the gate route and the submit route share, so
        // both read and write the same cached reveal.
        $gateCache = new GateCache();
        $gateCache->register();
        $gateContent = new GateContent($gateCookie, $gateCache);

        $contentGateBlock = new ContentGateBlock($formRenderer, $wprmRecipes, $gateCookie);
        $contentGateBlock->register();

        $gatedRecipeMetadata = new GatedRecipeMetadata($wprmRecipes);
        $gatedRecipeMetadata->register();

        $gateRegion = new GateRegion();
        $gateRegion->register();

        $gatedRecipeLinks = new GatedRecipeLinks($wprmRecipes);
        $gatedRecipeLinks->register();

        $formsController = new FormsController($formConfigCache, $wprmRecipes, null, $gateCookie, $gateContent);
        $formsController->register();

        $gateController = new GateController($gateContent, $gateCookie);
        $gateController->register();

        $pluginVersionPurge = new PluginVersionPurge();
        $pluginVersionPurge->register();

        $elevatedUserRemediation = new ElevatedUserRemediation();
        $elevatedUserRemediation->register();

        $contentPublisher->register();

        self::$registered = true;
    }
}
