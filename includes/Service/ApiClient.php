<?php

namespace GrocersList\Service;

use GrocersList\Model\LinkResponse;
use GrocersList\Settings\PluginSettings;
use GrocersList\Support\Config;
use GrocersList\Support\Logger;

class ApiClient
{
    /**
     * Seconds a form read waits on GRO unless its caller asks for less: the
     * form-config cache passes less when a page view waits on the read.
     */
    public const FORM_READ_TIMEOUT = 10;

    /**
     * Helper method to pass through response code
     *
     * @param mixed $response The API response (string body or WP_Error)
     * @return void
     */
    static function passResponseCode($response): void
    {
        // Handle WP_Error responses
        if (is_wp_error($response)) {
            wp_send_json_error([
                'error' => $response->get_error_message(),
            ], 500);
            return;
        }

        $status = wp_remote_retrieve_response_code($response);
        $_body = wp_remote_retrieve_body($response);
        $body = is_string($_body) ? json_decode($_body, true) : $_body;

        // Pass through non-2xx
        if ($status < 200 || $status >= 300) {
            wp_send_json_error($body, $status);
            return;
        }

        // Response appears to be successful
        wp_send_json_success($body);
    }

    static function postAppLinks(array $urls): LinkResponse
    {
        // Use PluginSettings to get API key with proper prefix handling
        $settings = new PluginSettings();
        $api_key = $settings->getApiKey();

        if (!$api_key) {
            return new LinkResponse([]);
        }

        $response = wp_remote_post("https://" . Config::getApiBaseDomain() . "/api/v1/creator-api/links", [
            'headers' => [
                'Content-Type' => 'application/json',
                'x-api-key' => $api_key,
                'x-gl-plugin-version' => Config::getPluginVersion(),
            ],
            'body' => json_encode(['urls' => $urls]),
        ]);

        if (is_wp_error($response)) {
            return new LinkResponse([]);
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($data)) {
            Logger::debug("API response could not be parsed: " . wp_remote_retrieve_body($response));
            return new LinkResponse([]);
        }
        return new LinkResponse($data);
    }

    /**
     * Validate API key and get creator configuration
     *
     * @param string $apiKey
     * @return string|\WP_Error Returns the response body or WP_Error on failure
     */
    static function validateApiKey(string $apiKey)
    {
        if (!$apiKey) return false;

        $response = wp_remote_get("https://" . Config::getApiBaseDomain() . "/api/v1/creator-api/validate-api-key", [
            'headers' => [
                'x-api-key' => $apiKey,
                'x-gl-plugin-version' => Config::getPluginVersion(),
            ],
        ]);

        if (is_wp_error($response)) {
            return false;
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);

        if (json_last_error()) {
            Logger::debug("API response could not be parsed: " . wp_remote_retrieve_body($response));
            return false;
        }

        return !!$data;
    }


    /**
     * Get creator membership settings
     *
     * @param string $apiKey
     * @param string $jwt
     * @param boolean $gated
     * @return string|\WP_Error Returns the response body or WP_Error on failure
     */
    static function getInitMemberships(string $apiKey, string $jwt, bool $gated = false)
    {
        if (!$apiKey) return new \WP_Error('invalid_api_key', 'Invalid API key');

        $response = wp_remote_get("https://" . Config::getApiBaseDomain()
            . "/api/v1/creator-api/init-memberships" .
            "?gated=" . $gated,
            [
                'headers' => [
                    'x-api-key' => $apiKey,
                    'x-gl-plugin-version' => Config::getPluginVersion(),
                    'Authorization' => $jwt ? "Bearer " . $jwt : null,
                ],
            ]);

        return $response;
    }

    /**
     * Record single membership event
     *
     * @param string $apiKey
     * @param string $event
     * @return string|\WP_Error Returns the response body or WP_Error on failure
     */
    static function recordMembershipEvent(string $apiKey, string $event)
    {
        if (!$apiKey) return new \WP_Error('invalid_api_key', 'Invalid API key');

        $response = wp_remote_post("https://" . Config::getApiBaseDomain() . "/api/v1/creator-api/followers/events", [
            'headers' => [
                'Content-Type' => 'application/json',
                'x-api-key' => $apiKey,
                'x-gl-plugin-version' => Config::getPluginVersion(),
            ],
            'body' => json_encode([
                'event' => $event,
            ])
        ]);

        return $response;
    }

    /**
     * Signup a follower
     *
     * @param string $apiKey
     * @param string $email
     * @param string $password
     * @param string $url
     * @param bool $emailMatchesWpUser
     * @param bool $wpUserIsElevated
     * @return string|\WP_Error
     */
    static function signupFollower(string $apiKey, string $email, string $password, string $url, bool $emailMatchesWpUser = false, bool $wpUserIsElevated = false)
    {
        if (!$apiKey) return new \WP_Error('invalid_api_key', 'Invalid API key');;

        $response = wp_remote_post("https://" . Config::getApiBaseDomain() . "/api/v1/creator-api/followers/signup", [
            'headers' => [
                'Content-Type' => 'application/json',
                'x-api-key' => $apiKey,
                'x-gl-plugin-version' => Config::getPluginVersion(),
            ],
            'body' => json_encode([
                'username' => $email,
                'password' => $password,
                'post_url' => $url,
                'emailMatchesWpUser' => $emailMatchesWpUser,
                'wpUserIsElevated' => $wpUserIsElevated,
            ])
        ]);

        return $response;
    }

    /**
     * Login a follower
     *
     * @param string $apiKey
     * @param string $email
     * @param string $password
     * @return string|\WP_Error
     */
    static function loginFollower(string $apiKey, string $email, string $password)
    {
        if (!$apiKey) return new \WP_Error('invalid_api_key', 'Invalid API key');;

        $response = wp_remote_post("https://" . Config::getApiBaseDomain() . "/api/v1/creator-api/followers/login", [
            'headers' => [
                'Content-Type' => 'application/json',
                'x-api-key' => $apiKey,
                'x-gl-plugin-version' => Config::getPluginVersion(),
            ],
            'body' => json_encode([
                'username' => $email,
                'password' => $password,
            ])
        ]);

        return $response;
    }

    /**
     * Verify a follower's email address
     *
     * @param string $apiKey
     * @param string $token
     * @return string|\WP_Error
     */
    static function verifyEmail(string $apiKey, string $token)
    {
        if (!$apiKey) return new \WP_Error('invalid_api_key', 'Invalid API key');;

        $response = wp_remote_post("https://" . Config::getApiBaseDomain() . "/api/v1/creator-api/followers/verify-email", [
            'headers' => [
                'Content-Type' => 'application/json',
                'x-api-key' => $apiKey,
                'x-gl-plugin-version' => Config::getPluginVersion(),
            ],
            'body' => json_encode([
                'token' => $token,
            ]),
            'timeout' => 10,
        ]);

        return $response;
    }

    /**
     * Send password reset email
     *
     * @param string $apiKey
     * @param string $email
     * @return string|\WP_Error
     */
    static function forgotPassword(string $apiKey, string $email)
    {
        if (!$apiKey) return new \WP_Error('invalid_api_key', 'Invalid API key');;

        $response = wp_remote_post("https://" . Config::getApiBaseDomain() . "/api/v1/creator-api/followers/forgot-password", [
            'headers' => [
                'Content-Type' => 'application/json',
                'x-api-key' => $apiKey,
                'x-gl-plugin-version' => Config::getPluginVersion(),
            ],
            'body' => json_encode([
                'email' => $email,
                'blog_url' => get_bloginfo('url'),
            ])
        ]);

        return $response;
    }

    /**
     * Reset password
     *
     * @param string $apiKey
     * @param string $email
     * @return string|\WP_Error
     */
    static function resetPassword(string $apiKey, string $token, string $password)
    {
        if (!$apiKey) return new \WP_Error('invalid_api_key', 'Invalid API key');;

        $response = wp_remote_post("https://" . Config::getApiBaseDomain() . "/api/v1/creator-api/followers/reset-password", [
            'headers' => [
                'Content-Type' => 'application/json',
                'x-api-key' => $apiKey,
                'x-gl-plugin-version' => Config::getPluginVersion(),
            ],
            'body' => json_encode([
                'token' => $token,
                'password' => $password,
            ])
        ]);

        return $response;
    }

    /**
     * Generate Stripe checkout session and redirect to checkout session url
     *
     * @param string $apiKey
     * @param string $jwt
     * @param string $redirectUrl
     * @return string|\WP_Error
     */
    static function checkoutFollower(string $apiKey, string $jwt, string $redirectUrl)
    {
        if (!$apiKey) return new \WP_Error('invalid_api_key', 'Invalid API key');;
        if (!$redirectUrl) return new \WP_Error('missing_param', 'Missing redirectUrl');;

        $response = wp_remote_get("https://" . Config::getApiBaseDomain() . "/api/v1/creator-api/followers/checkout?redirect=" . urlencode($redirectUrl), [
            'headers' => [
                'x-api-key' => $apiKey,
                'x-gl-plugin-version' => Config::getPluginVersion(),
                'Authorization' => $jwt ? "Bearer " . $jwt : null,
            ],
        ]);

        return $response;
    }

    /**
     * Check follower membership status
     *
     * @param string $apiKey
     * @param string $jwt
     * @return string|\WP_Error
     */
    static function checkFollowerMembershipStatus(string $apiKey, string $jwt, string $redirectUrl)
    {
        if (!$apiKey) return new \WP_Error('invalid_api_key', 'Invalid API key');;
        if (!$redirectUrl) return new \WP_Error('missing_param', 'Missing redirectUrl');;

        $response = wp_remote_get("https://" . Config::getApiBaseDomain() . "/api/v1/creator-api/followers/me?redirect=" . urlencode($redirectUrl), [
            'headers' => [
                'x-api-key' => $apiKey,
                'x-gl-plugin-version' => Config::getPluginVersion(),
                'Authorization' => $jwt ? "Bearer " . $jwt : null,
            ],
        ]);

        return $response;
    }

    /**
     * Buy a membership gift: creates the gift and a Stripe checkout session.
     *
     * Waits up to 15s: GRO makes up to three Stripe calls in a row before it
     * answers, and giving up sooner would leave an unpaid gift and a Checkout
     * session the buyer never sees.
     *
     * @param string $apiKey
     * @param string $jwt
     * @param string $recipientName
     * @param string $recipientEmail
     * @param string $recipientMessage
     * @param int|null $termMonths Omitted from the request when null so the server default applies.
     * @param string $redirectUrl
     * @param string $deliverAt ISO 8601 date-time with a timezone designator. Omitted when empty, which GRO reads as deliver now.
     * @param string $timezone IANA zone name, e.g. America/New_York. Omitted when empty.
     * @return array|\WP_Error
     */
    static function buyMembershipGift(string $apiKey, string $jwt, string $recipientName, string $recipientEmail, string $recipientMessage = '', ?int $termMonths = null, string $redirectUrl = '', string $deliverAt = '', string $timezone = '')
    {
        if (!$apiKey) return new \WP_Error('invalid_api_key', 'Invalid API key');

        $body = [
            'recipientName' => $recipientName,
            'recipientEmail' => $recipientEmail,
        ];
        if ($recipientMessage !== '') {
            $body['recipientMessage'] = $recipientMessage;
        }
        if ($termMonths !== null) {
            $body['termMonths'] = $termMonths;
        }
        if ($redirectUrl !== '') {
            $body['redirectUrl'] = $redirectUrl;
        }
        if ($deliverAt !== '') {
            $body['deliverAt'] = $deliverAt;
        }
        if ($timezone !== '') {
            $body['timezone'] = $timezone;
        }

        $response = wp_remote_post("https://" . Config::getApiBaseDomain() . "/api/v1/creator-api/followers/membership-gifts", [
            'headers' => [
                'Content-Type' => 'application/json',
                'x-api-key' => $apiKey,
                'x-gl-plugin-version' => Config::getPluginVersion(),
                'Authorization' => $jwt ? "Bearer " . $jwt : null,
            ],
            'body' => wp_json_encode($body),
            'timeout' => 15,
        ]);

        return $response;
    }

    /**
     * The buyer's read of their membership gift; includes the redemption code
     * once payment settles. Waits up to 15s, as the other gift calls do.
     *
     * @param string $apiKey
     * @param string $jwt
     * @param string $membershipGiftId
     * @return array|\WP_Error
     */
    static function getMembershipGift(string $apiKey, string $jwt, string $membershipGiftId)
    {
        if (!$apiKey) return new \WP_Error('invalid_api_key', 'Invalid API key');

        $response = wp_remote_get("https://" . Config::getApiBaseDomain() . "/api/v1/creator-api/followers/membership-gifts/" . rawurlencode($membershipGiftId), [
            'headers' => [
                'x-api-key' => $apiKey,
                'x-gl-plugin-version' => Config::getPluginVersion(),
                'Authorization' => $jwt ? "Bearer " . $jwt : null,
            ],
            'timeout' => 15,
        ]);

        return $response;
    }

    /**
     * Redeem a membership gift code. The code goes in the POST body only —
     * never a URL or a log line.
     *
     * Waits up to 15s: GRO asks Stripe whether the redeemer already
     * subscribes before it grants the gift, and giving up sooner would show
     * them an error for a gift they had just redeemed.
     *
     * @param string $apiKey
     * @param string $jwt
     * @param string $code
     * @return array|\WP_Error
     */
    static function redeemMembershipGift(string $apiKey, string $jwt, string $code)
    {
        if (!$apiKey) return new \WP_Error('invalid_api_key', 'Invalid API key');

        $response = wp_remote_post("https://" . Config::getApiBaseDomain() . "/api/v1/creator-api/followers/membership-gifts/redeem", [
            'headers' => [
                'Content-Type' => 'application/json',
                'x-api-key' => $apiKey,
                'x-gl-plugin-version' => Config::getPluginVersion(),
                'Authorization' => $jwt ? "Bearer " . $jwt : null,
            ],
            'body' => wp_json_encode([
                'code' => $code,
            ]),
            'timeout' => 15,
        ]);

        return $response;
    }

    /**
     * Clear the membership records for the given emails server-side.
     *
     * @param string $apiKey
     * @param string[] $emails
     * @return array|\WP_Error
     */
    static function deleteFollowers(string $apiKey, array $emails)
    {
        if (!$apiKey) return new \WP_Error('invalid_api_key', 'Invalid API key');

        $response = wp_remote_post("https://" . Config::getApiBaseDomain() . "/api/v1/creator-api/followers/purge", [
            'headers' => [
                'Content-Type' => 'application/json',
                'x-api-key' => $apiKey,
                'x-gl-plugin-version' => Config::getPluginVersion(),
            ],
            'body' => json_encode(['emails' => array_values($emails)]),
            'timeout' => 15,
        ]);

        return $response;
    }

    /**
     * Notify the GL server of the WordPress user id that was created (or reused)
     * for the currently-authenticated follower. Enables the server to reliably
     * identify which WP user to delete on Stripe subscription cancellation.
     *
     * Failures are swallowed: this is a best-effort side-channel update, not a
     * required leg of the membership signup flow.
     *
     * @param string $apiKey
     * @param string $jwt
     * @param int $wpUserId
     * @return string|\WP_Error
     */
    static function patchFollowerWpUserId(string $apiKey, string $jwt, int $wpUserId)
    {
        if (!$apiKey) return new \WP_Error('invalid_api_key', 'Invalid API key');
        if (!$jwt) return new \WP_Error('missing_jwt', 'Missing JWT');
        if ($wpUserId <= 0) return new \WP_Error('invalid_param', 'Invalid wpUserId');

        $response = wp_remote_request("https://" . Config::getApiBaseDomain() . "/api/v1/creator-api/followers/me/wp-user", [
            'method' => 'PATCH',
            'headers' => [
                'Content-Type' => 'application/json',
                'x-api-key' => $apiKey,
                'x-gl-plugin-version' => Config::getPluginVersion(),
                'Authorization' => "Bearer " . $jwt,
            ],
            'body' => json_encode([
                'wpUserId' => $wpUserId,
            ]),
        ]);

        if (is_wp_error($response)) {
            Logger::debug("patchFollowerWpUserId transport error: " . $response->get_error_message());

            return $response;
        }

        $status = wp_remote_retrieve_response_code($response);
        if ($status >= 400) {
            Logger::debug("patchFollowerWpUserId non-2xx status " . $status . ": " . wp_remote_retrieve_body($response));
        }

        return $response;
    }

    /**
     * Fetch the list of follower accounts on this creator whose WP users the
     * plugin still needs to delete (or dissociate). Polled hourly by WP-Cron.
     *
     * @param string $apiKey
     * @return array|\WP_Error Decoded response body, or WP_Error on transport
     *                         failure / missing api key.
     */
    static function getWpCleanupPending(string $apiKey)
    {
        if (!$apiKey) return new \WP_Error('grocerslist_missing_api_key', 'Missing API key');

        $response = wp_remote_get("https://" . Config::getApiBaseDomain() . "/api/v1/creator-api/wp-cleanup/pending", [
            'headers' => [
                'x-gl-plugin-version' => Config::getPluginVersion(),
                'x-api-key' => $apiKey,
            ],
        ]);

        if (is_wp_error($response)) {
            Logger::debug("getWpCleanupPending transport error: " . $response->get_error_message());

            return $response;
        }

        $status = wp_remote_retrieve_response_code($response);
        if ($status < 200 || $status >= 300) {
            Logger::debug("getWpCleanupPending non-2xx status " . $status . ": " . wp_remote_retrieve_body($response));

            return $response;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($body)) {
            Logger::debug("getWpCleanupPending: response body could not be parsed as JSON");

            return ['pending' => []];
        }

        return $body;
    }

    /**
     * Acknowledge to the GL server that the plugin has processed a set of
     * pending cleanup entries (deleted the WP user, dissociated on multi-creator,
     * or noticed the WP user was already gone). The server can then clear its
     * cleanup flag for those follower accounts.
     *
     * @param string $apiKey
     * @param array<int, string> $followerAccountIds
     * @return array|\WP_Error|null Null when called with an empty id list.
     */
    static function postWpCleanupComplete(string $apiKey, array $followerAccountIds)
    {
        if (!$apiKey) return new \WP_Error('grocerslist_missing_api_key', 'Missing API key');
        if (empty($followerAccountIds)) return null;

        $response = wp_remote_post("https://" . Config::getApiBaseDomain() . "/api/v1/creator-api/wp-cleanup/complete", [
            'headers' => [
                'Content-Type' => 'application/json',
                'x-gl-plugin-version' => Config::getPluginVersion(),
                'x-api-key' => $apiKey,
            ],
            'body' => json_encode([
                'followerAccountIds' => array_values($followerAccountIds),
            ]),
        ]);

        if (is_wp_error($response)) {
            Logger::debug("postWpCleanupComplete transport error: " . $response->get_error_message());

            return $response;
        }

        $status = wp_remote_retrieve_response_code($response);
        if ($status < 200 || $status >= 300) {
            Logger::debug("postWpCleanupComplete non-2xx status " . $status . ": " . wp_remote_retrieve_body($response));
        }

        return $response;
    }

    /**
     * The creator's active GRO forms (GL_ListGrowthFormConfig[] under "data"),
     * for the GRO Form block's picker and for the default form a shortcode
     * without an id shows. Returns the raw response: FormConfigCache reads its
     * status, ETag and body.
     *
     * @param string $apiKey
     * @param string|null $etag The ETag of the copy the site holds, sent as
     *                          If-None-Match; GRO answers 304 when it is current.
     * @param int $timeout Seconds to wait. FormConfigCache passes 2 when a
     *                     page view waits on the read (nothing stored, or a
     *                     refresh event WP-Cron left unrun), and keeps the
     *                     default 10 off the render path: a refresh, GRO's
     *                     hint and the block editor.
     * @return array|\WP_Error
     */
    static function getForms(string $apiKey, ?string $etag = null, int $timeout = self::FORM_READ_TIMEOUT)
    {
        if (!$apiKey) return new \WP_Error('invalid_api_key', 'Invalid API key');

        return wp_remote_get("https://" . Config::getApiBaseDomain() . "/api/v1/creator-api/forms", [
            'headers' => self::formReadHeaders($apiKey, $etag),
            'timeout' => max(1, $timeout),
        ]);
    }

    /**
     * One GRO form's config (GL_ListGrowthFormConfig). GRO answers 404 for an
     * archived form or another creator's hash. Returns the raw response.
     *
     * @param string $apiKey
     * @param string $hash
     * @param string|null $etag Sent as If-None-Match, as for getForms().
     * @param int $timeout Seconds to wait, as for getForms().
     * @return array|\WP_Error
     */
    static function getForm(string $apiKey, string $hash, ?string $etag = null, int $timeout = self::FORM_READ_TIMEOUT)
    {
        if (!$apiKey) return new \WP_Error('invalid_api_key', 'Invalid API key');

        return wp_remote_get("https://" . Config::getApiBaseDomain() . "/api/v1/creator-api/forms/" . rawurlencode($hash), [
            'headers' => self::formReadHeaders($apiKey, $etag),
            'timeout' => max(1, $timeout),
        ]);
    }

    /**
     * The creator's popup: { data: GL_ListGrowthFormConfig | null }, the
     * config of the POPUP form they have on, with its popup settings, or null
     * when none is on. Returns the raw response, as getForms() does.
     *
     * @param string $apiKey
     * @param string|null $etag Sent as If-None-Match, as for getForms().
     * @param int $timeout Seconds to wait, as for getForms().
     * @return array|\WP_Error
     */
    static function getPopup(string $apiKey, ?string $etag = null, int $timeout = self::FORM_READ_TIMEOUT)
    {
        if (!$apiKey) return new \WP_Error('invalid_api_key', 'Invalid API key');

        return wp_remote_get("https://" . Config::getApiBaseDomain() . "/api/v1/creator-api/popup", [
            'headers' => self::formReadHeaders($apiKey, $etag),
            'timeout' => max(1, $timeout),
        ]);
    }

    /**
     * Submit a visitor's GRO form. GRO resolves what to do from the form
     * itself (its tags and its follow-up), so the payload carries only what
     * the visitor typed and the page they were on. Returns the raw response
     * so the caller can map GRO's status onto its own REST answer.
     *
     * Waits up to 25s: for a Save to Email form GRO unfurls the page, fetching
     * it and copying its image, and sends the email before it answers. Timing
     * out while GRO is still working would show the visitor an error for an
     * email that still goes out, and their retry would send it again. 25s
     * stays under the 30s at which GRO's API cuts a request off; PHP's
     * max_execution_time, often 30s, still covers the wait.
     *
     * GRO's spam check refuses a submission with 498 and a code,
     * captcha_required or captcha_failed, which the caller maps; GRO checks
     * this body strictly, so captcha goes only for a form whose config asks
     * for the check (Blocks\FormCaptcha).
     *
     * @param string $apiKey
     * @param string $hash
     * @param array $payload {email, firstName?, subscribe, optInShown, page: {url, title, categories, imageUrl?}, captcha?: {provider: 'GRO', token?}}
     * @param string|null $scriptVersion The version the form's view script
     *                                   reported (FormsController::scriptVersion()),
     *                                   sent as x-gl-form-script-version; no
     *                                   such header without one.
     * @return array|\WP_Error
     */
    static function submitForm(string $apiKey, string $hash, array $payload, ?string $scriptVersion = null)
    {
        if (!$apiKey) return new \WP_Error('invalid_api_key', 'Invalid API key');

        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'x-api-key' => $apiKey,
            'x-gl-plugin-version' => Config::getPluginVersion(),
        ];
        if ((string) $scriptVersion !== '') {
            $headers['x-gl-form-script-version'] = $scriptVersion;
        }

        return wp_remote_post("https://" . Config::getApiBaseDomain() . "/api/v1/creator-api/forms/" . rawurlencode($hash) . "/submit", [
            'headers' => $headers,
            'body' => wp_json_encode($payload),
            'timeout' => 25,
        ]);
    }

    /**
     * Send GRO the site's public posts for the creator's Digests. A batch is
     * one action: publish and update entries carry PostPayload::post()'s
     * shape, unpublish entries only their sourceKey. GRO answers 202 with
     * { accepted: n }.
     *
     * @param array<int, array<string, mixed>> $posts At most 50.
     * @param string $action publish, update or unpublish.
     * @return array|\WP_Error GRO's decoded body on a 2xx; a WP_Error without
     *                         a key, on a transport failure, and for any
     *                         other status (its data carries the status).
     */
    static function postContentPosts(array $posts, string $action)
    {
        return self::postContent('posts', [
            'action' => $action,
            'posts' => array_values($posts),
        ], __FUNCTION__);
    }

    /**
     * Send GRO the site's category and tag names, which the Digest setup
     * offers to filter by. Each list is the site's whole list and replaces
     * the one GRO holds; an empty one means the site has none. GRO answers
     * 200 with { accepted: { categories: n, tags: n } }.
     *
     * @param array<int, string> $categories At most 500 names of up to 100 characters.
     * @param array<int, string> $tags At most 500 names of up to 100 characters.
     * @return array|\WP_Error GRO's decoded body on a 2xx; a WP_Error without
     *                         a key, on a transport failure, and for any
     *                         other status (its data carries the status).
     */
    static function postContentTerms(array $categories, array $tags)
    {
        return self::postContent('terms', [
            'categories' => array_values($categories),
            'tags' => array_values($tags),
        ], __FUNCTION__);
    }

    /**
     * POST $body as JSON to GRO's content route $route with the site's key:
     * the request postContentPosts() and postContentTerms() make.
     *
     * @param array<string, mixed> $body
     * @param string $caller The method the debug log names.
     * @return array|\WP_Error GRO's decoded body on a 2xx; a WP_Error without
     *                         a key, on a transport failure, and for any
     *                         other status (its data carries the status).
     */
    private static function postContent(string $route, array $body, string $caller)
    {
        $apiKey = PluginSettings::getApiKey();
        if (!$apiKey) return new \WP_Error('grocerslist_missing_api_key', 'Missing API key');

        $response = wp_remote_post("https://" . Config::getApiBaseDomain() . "/api/v1/creator-api/content/" . $route, [
            'headers' => [
                'Content-Type' => 'application/json',
                'x-api-key' => $apiKey,
                'x-gl-plugin-version' => Config::getPluginVersion(),
            ],
            'body' => wp_json_encode($body),
            'timeout' => 10,
        ]);

        if (is_wp_error($response)) {
            Logger::debug($caller . " transport error: " . $response->get_error_message());

            return $response;
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        if ($status < 200 || $status >= 300) {
            Logger::debug($caller . " non-2xx status " . $status . ": " . wp_remote_retrieve_body($response));

            return new \WP_Error('grocerslist_content_not_accepted', 'GRO answered ' . $status, ['status' => $status]);
        }

        $decoded = json_decode((string) wp_remote_retrieve_body($response), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array<string, string>
     */
    private static function formReadHeaders(string $apiKey, ?string $etag): array
    {
        $headers = [
            'Accept' => 'application/json',
            'x-api-key' => $apiKey,
            'x-gl-plugin-version' => Config::getPluginVersion(),
        ];

        if ($etag !== null && $etag !== '') {
            $headers['If-None-Match'] = $etag;
        }

        return $headers;
    }

    /**
     * The creator's switch for spam protection on their GRO forms. GRO keeps
     * it (HQ changes it too), and every form config carries it as
     * spamProtection.enabled, which is what rendering and the submit route
     * read (Blocks\FormCaptcha).
     *
     * @param string $apiKey
     * @return bool|\WP_Error Whether it is on; a WP_Error without a key, on a
     *                        transport failure, for any status but a 2xx (its
     *                        data carries the status: 404 from a GRO before
     *                        the switch, also for a 2xx that is not a JSON
     *                        object, below) and for a 2xx JSON object without
     *                        a boolean enabled.
     */
    static function getFormSpamProtection(string $apiKey)
    {
        return self::formSpamProtection($apiKey, null);
    }

    /**
     * Turns the switch on or off; GRO then sends the site its hint for each
     * form, as for an edit. GRO checks the body strictly: enabled alone.
     *
     * @param string $apiKey
     * @param bool $enabled
     * @return bool|\WP_Error As getFormSpamProtection(): the switch as GRO
     *                        now has it.
     */
    static function updateFormSpamProtection(string $apiKey, bool $enabled)
    {
        return self::formSpamProtection($apiKey, $enabled);
    }

    /**
     * @return bool|\WP_Error
     */
    private static function formSpamProtection(string $apiKey, ?bool $enabled)
    {
        if (!$apiKey) return new \WP_Error('invalid_api_key', 'Invalid API key');

        $url = "https://" . Config::getApiBaseDomain() . "/api/v1/creator-api/form-spam-protection";
        $headers = [
            'Accept' => 'application/json',
            'x-api-key' => $apiKey,
            'x-gl-plugin-version' => Config::getPluginVersion(),
        ];

        $response = $enabled === null
            ? wp_remote_get($url, [
                'headers' => $headers,
                'timeout' => self::FORM_READ_TIMEOUT,
            ])
            : wp_remote_post($url, [
                'headers' => $headers + ['Content-Type' => 'application/json'],
                'body' => wp_json_encode(['enabled' => $enabled]),
                'timeout' => self::FORM_READ_TIMEOUT,
            ]);

        if (is_wp_error($response)) {
            Logger::debug("formSpamProtection transport error: " . $response->get_error_message());

            return $response;
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        $body = json_decode((string) wp_remote_retrieve_body($response));
        if ($status < 200 || $status >= 300 || !is_object($body) || !is_bool($body->enabled ?? null)) {
            // A GRO without the switch has no API route for it: Express
            // answers the POST with a 404, but its web app answers the GET
            // with its page and a 200, as for any path it does not know. A
            // 2xx that is not a JSON object is that GRO.
            $missing = $status >= 200 && $status < 300 && !is_object($body);
            Logger::debug("formSpamProtection: GRO answered " . $status . ($missing ? ' without a JSON object' : ''));

            return new \WP_Error('grocerslist_spam_protection_unavailable', 'GRO answered ' . $status, ['status' => $missing ? 404 : $status]);
        }

        return $body->enabled;
    }

    static function updateMembershipsEnabled(string $apiKey, string $enabled)
    {
        if (!$apiKey) return new \WP_Error('invalid_api_key', 'Invalid API key');;
        if ($enabled === '') return new \WP_Error('missing_param', 'Missing enabled parameter');;
        if (!in_array($enabled, ['0', '1'], true)) return new \WP_Error('invalid_param', 'Invalid enabled parameter - must be "0" or "1"');;

        $response = wp_remote_post("https://" . Config::getApiBaseDomain() . "/api/v1/creator-api/membership-settings", [
            'headers' => [
                'x-api-key' => $apiKey,
                'x-gl-plugin-version' => Config::getPluginVersion(),
                'Content-Type' => 'application/json',
            ],
            'body' => json_encode([
                'enabled' => !!$enabled
            ])
        ]);

        return $response;
    }
}
