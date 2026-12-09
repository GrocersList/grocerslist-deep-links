=== GRO ===
Contributors: grocerslist
Tags: email marketing, forms, memberships, content gating, affiliate
Requires at least: 4.4
Tested up to: 7.1
Stable tag: 1.35.1
Requires PHP: 7.4
License: GPLv3
License URI: https://www.gnu.org/licenses/gpl-3.0.html

GRO is a platform to grow your email list, send emails and sequences, gate content, sell memberships, and earn more with Amazon deep links.

== Description ==

GRO brings together the tools creators need to grow an audience and earn more from their traffic, all inside WordPress:

* **Email Marketing Suite**: build your list and send emails from one place
* **Embedded Forms**: capture subscribers anywhere on your site
* **Save to Email Forms**: let readers email themselves a post or recipe
* **Gated Content Forms**: unlock content in exchange for an email address
* **Emails & Email Sequences**: send broadcasts and automated sequences
* **Paid Memberships**: offer an ad-free or members-only experience
* **Amazon Deep Links**: open affiliate links in the Amazon app

= Email Marketing Suite =

Grow and engage your audience without stitching together separate tools. Every subscriber captured through a GRO form lands in your GRO email list, ready for broadcasts and automated sequences.

= Embedded Forms =

Add a signup form to any post, page, or sidebar with the GRO Form block or a shortcode. Forms include built-in spam protection and an optional consent checkbox.

= Save to Email Forms =

Give readers an easy way to keep your content. A save form sends the post or recipe straight to their inbox, and adds them to your list at the same time.

= Gated Content Forms =

Use the GRO Content Gate block to put part of a post behind an email signup. Readers enter their email to unlock the rest, so your best content grows your list.

= Emails & Email Sequences =

Send one-off emails to your subscribers, or set up sequences that go out automatically, such as a welcome series for new signups or follow-ups for readers who saved a post.

= Paid Memberships =

* Set a membership price for an ad-free experience on Raptive or Mediavine
* Make specific posts or pages exclusive to members
* Handle checkout and member logins through GRO, with payments processed by Stripe
* Sync paying members to email tools such as Kit, Flodesk, MailerLite, and Mailchimp
* Let fans buy a membership as a gift for someone else, delivered right away or on a date they pick

= Amazon Deep Links =

* Scan your existing posts for Amazon links
* Convert published Amazon links into deep links that open in the Amazon app, which convert 3-5X more than browser links

== Features ==

* Email marketing suite built into WordPress
* Embedded signup forms (block and shortcode)
* Save to email forms for posts and recipes
* Gated content forms with the GRO Content Gate block
* Email broadcasts and automated email sequences
* Spam protection and optional consent checkbox on all forms
* Paid memberships with ad-free and members-only content
* Member sync to Kit, Flodesk, MailerLite, and Mailchimp
* Amazon link scanning and app deep-link conversion

== Blocks ==

* **GRO Form**: embed a signup or save to email form
* **GRO Content Gate**: gate content behind an email signup

== External services ==

The plugin connects to GRO (formerly Grocers List), the service behind your GRO account, provided by GRO Holdings, Inc. For Amazon deep links, GRO forms, Digests and paid memberships it calls GRO's API at app.grocerslist.com from your site's server, with the API key you save in the plugin's settings:

* **Amazon deep links.** When a post is saved, and when the plugin scans your existing posts, it sends GRO the Amazon links in them, plus non-personal HTTP metadata, and gets back GRO short links (linksta.io) that open in the Amazon app. Your pages show those links in place of the Amazon ones, so a visitor who taps one passes through GRO's link service on the way to Amazon.
* **Posts for Digests.** GRO builds your Digest emails, roundups of your newest posts, from the posts on your site. When you publish or update a post, a page or a post of another public type that your site's search shows (not, say, a page builder's templates), the plugin sends GRO that post's public details: its title, URL, excerpt (or, without one, the description Yoast SEO or Rank Math keeps for it; for a members-only post, only an excerpt written for it, never its opening words), featured image URL, category and tag names, post type, publish and last-modified dates, whether it is for members only, and for a post with a WP Recipe Maker recipe, the recipe's courses, cuisines, keywords, total time, rating and servings. When you change a category's membership setting, or rename or delete a category or tag, it sends that category's or tag's posts again. Once an hour it sends again the posts published, edited or unpublished in the last day that GRO did not take, and once, after updating or connecting your GRO account (and again when you turn this back on or reactivate the plugin), it sends your 20 newest posts, trying again an hour later until GRO has taken them, five tries in all at most. When sending resumes (you turn this back on, reactivate the plugin, or save your GRO API key after clearing the plugin's settings), the hourly sync reaches back to when it stopped: the posts published, edited or unpublished meanwhile go too, and for each post GRO had that was deleted while this was off (the 500 most recent), its id alone, so GRO drops it. A post deleted while the plugin is deactivated is not seen, and stays in GRO. It also sends GRO the names of your categories and tags: all of them, whether or not a post has them, up to 500 of each, so you can pick them when you set up a Digest in GRO. They go when you add, rename or delete a category or tag, once an hour, and before your 20 newest posts, and are only the names, as you wrote them on your site. Only published posts without a password are sent, never a draft, a private post, the author or any visitor data; when a post is unpublished, trashed or deleted, the plugin sends GRO only the post's id so GRO drops it. You can turn this off in the plugin's settings ("Send new posts to GRO").
* **GRO form designs.** The GRO Form and GRO Content Gate blocks and the `[gro_form]` and `[gro_save_to_email]` shortcodes show forms you design in GRO. When it shows a form, and when the block editor lists your forms, the plugin fetches that form's design (its copy, layout and colors) or your list of forms from GRO. To show your GRO popup on your pages, it also fetches from GRO (`/api/v1/creator-api/popup`) whether you have a popup on and, if so, its design and settings: who it is for, the pages it shows on, when it opens and how long a closed one stays closed. These requests carry no visitor data. Whether a visitor sees the popup is decided in their browser, with two cookies the plugin's form script sets for your site and never sends to GRO: one after the visitor closes the popup or signs up through it, one when they arrive from a link in one of your GRO emails. The banner and the profile photo or logo a form or your popup shows are images visitors' browsers load from GRO's media server (media.gro.co), as they do any image on the page; a logo GRO could not copy there loads from its original address.
* **GRO form submissions.** When a visitor submits one of your GRO forms, your popup included, the plugin sends GRO the form's id, the visitor's email address, their first name if the form asks for one, whether the page showed the form's checkbox (the Save to Email opt-in, or the consent box on a signup form, content gate or popup) and whether they ticked it, and the page they were on (your home page for a popup on a page that is no single post): its URL (pointing at the WP Recipe Maker recipe card when there is one), its title or recipe name, its category names and its featured or recipe image URL. GRO then does what you set the form up to do: it adds the visitor to your contacts with the form's tags (and "Category:" tags from the page's categories), sends the email and/or adds them to the sequence you chose, and for a Save to Email form it fetches the page to build the email's preview image and emails the visitor a link to it. When a Save to Email form shows the opt-in and the visitor leaves it unticked, GRO only sends that email and does not add the visitor to your contacts. No WordPress user account is created.
* **Form updates from GRO.** When you edit a form, turn your popup on or off, or change the brand colors your forms use, GRO sends your site a notice at the plugin's `grocerslist/v1/forms/invalidate` REST route. It names the form, says whether it is your popup, and carries no visitor data. The plugin then fetches that form, or your popup, from GRO again and, if it changed, clears your page cache.
* **Advanced Tracking.** When you turn on Advanced Tracking for Raptive or Mediavine in GRO, GRO's answer to a successful GRO form submission includes the visitor's hashed email address (a SHA-256 hash, not the address itself). The plugin's form script hands it to the Raptive or Mediavine ad script already on your page, which passes it to that ad network as it does the hash on the links GRO sends, and when the form sends the visitor to another page after they sign up, that page's address carries it too, except a redirect to GRO's own links (gro.co, grocerslist.com, linksta.io and their subdomains), which goes exactly as you set it. When a form shows the opt-in checkbox and the visitor leaves it unticked, the plugin hands the ad script nothing and adds no hash to that page's address. The plugin makes no extra request for this and does not store the hash. Separately from the plugin: an ad network's identity script — the kind your ad partner loads on your pages, which this plugin does not load — can read your pages' email fields itself. On a GRO test site, observed on 2026-10-07, such a script hashed and sent the typed address as soon as the email field lost focus, with no form submission and whatever the checkbox said. The plugin does not load that script and cannot switch it off; what it collects is between you and your ad network. The plugin's own part: after a successful sign-up the visitor's browser remembers the address, and the plugin fills it into a GRO form's email field on later page views, as it does for a signed-in member.
* **Paid memberships.** When memberships are on, your pages load GRO's membership script from wp-plugin.grocerslist.com in visitors' browsers. When a visitor signs up, logs in, confirms their email or resets their password, the plugin sends GRO what they entered (their email address and password, or the code from GRO's email, with a new password for a reset) and, on sign-up, the page they were on and whether the address belongs to one of your site's WordPress users (and whether that user can edit the site); GRO keeps their member account and sends them to Stripe to pay. For signed-in members the plugin asks GRO whether their membership is active and tells GRO the id of the WordPress account the plugin signs them in with, and every hour it asks GRO which members have left so it can remove those accounts. It also tells GRO when a visitor sees a members-only gate or taps the membership bar, without any visitor data. When you offer memberships as gifts, a signed-in visitor buying one sends GRO the recipient's name and email address, the page to bring them back to, and, if given, a message, how long the gift lasts, and a date to deliver it on with their time zone; GRO emails the recipient the gift and the buyer a receipt. Opening a gift link and signing in sends GRO the gift's code to redeem it.

GRO's [Creator Terms of Service](https://gro.co/creator-tos) and [Privacy Policy](https://gro.co/privacy). More detail: [How we use external services and what data we collect](https://github.com/GrocersList/grocerslist-deep-links/blob/main/docs/EXTERNAL_SERVICES.md).

The plugin also uses Google reCAPTCHA Enterprise, provided by Google LLC, for GRO forms' spam protection. GRO uses it as Google Cloud's customer, under Google Cloud's terms. Spam protection is off until you turn it on, in GRO (Emails → Settings) or in the plugin's settings (GRO → Spam Protection). Once it is on and GRO's spam check is available for your account (you need no Google account or keys), each of your GRO forms loads Google's reCAPTCHA script (`https://www.google.com/recaptcha/enterprise.js`, with GRO's site key) in the visitor's browser the first time the visitor clicks, taps or types in the form, or submits it; a popup opening loads nothing until the visitor does. Pages whose GRO forms do not have the check never load it. The script collects hardware and software information, such as device and application data, sends it to Google, and sets a `_grecaptcha` cookie in the visitor's browser. When the visitor submits the form, the script gets a token from Google, which the form sends to your site with the submission; your site passes it on to GRO, and GRO sends it to Google's reCAPTCHA Enterprise API to check it. Google processes this data on GRO's behalf, only for security, fraud and abuse prevention: here, telling people from bots. The plugin stores neither the token nor anything reCAPTCHA collects. Under each such form the plugin shows the notice "This site is protected by reCAPTCHA." We recommend mentioning spam protection by Google reCAPTCHA in your site's privacy policy. [Google Cloud Terms of Service](https://cloud.google.com/terms) and [Google Cloud Privacy Notice](https://cloud.google.com/terms/cloud-privacy-notice).

In the plugin's settings (GRO → Spam Protection) you can turn spam protection on or off for your GRO forms (it is off until you turn it on), a switch GRO keeps for your account: the plugin reads and changes it through GRO's API with your site's GRO API key, sending only whether it is on. You can also use keys of your own with Google reCAPTCHA v3 or Cloudflare Turnstile instead of GRO's check. Your keys stay on your site: the secret key is sent only to that service, never to GRO, never shown in any page, and never logged; GRO is only told whether a submission passed. When you save a secret key, your site sends it once to that service's `siteverify` address (below) with a placeholder in place of a visitor's token, to check the key.

With your own Google reCAPTCHA keys (Google reCAPTCHA v3, provided by Google LLC; you are Google's customer under your own agreement with Google, for reCAPTCHA Google Cloud's terms), each of your GRO forms loads Google's reCAPTCHA script (`https://www.google.com/recaptcha/api.js`, with your site key) in the visitor's browser the first time the visitor clicks, taps or types in the form, or submits it. The script collects hardware and software information, such as device and application data, sends it to Google, and sets a `_grecaptcha` cookie in the visitor's browser. When the visitor submits the form, the script gets a token from Google, which the form sends to your site; your site's server sends that token and your secret key to Google (`https://www.google.com/recaptcha/api/siteverify`) to check it, and nothing else, not the visitor's IP address. The plugin stores neither the token nor anything reCAPTCHA collects. Under each such form the plugin shows the notice "This site is protected by reCAPTCHA." We recommend mentioning spam protection by Google reCAPTCHA in your site's privacy policy. [Google Cloud Terms of Service](https://cloud.google.com/terms) and [Google Cloud Privacy Notice](https://cloud.google.com/terms/cloud-privacy-notice).

With your own Cloudflare Turnstile keys (Cloudflare Turnstile, provided by Cloudflare, Inc.; you are Cloudflare's customer), each of your GRO forms loads Cloudflare's Turnstile script (`https://challenges.cloudflare.com/turnstile/v0/api.js`) in the visitor's browser the first time the visitor clicks, taps or types in the form, or submits it. When the visitor submits the form, the plugin shows Cloudflare's widget inside it, with your site key: it runs a check in the visitor's browser, which sends Cloudflare information about the browser and the device (such as its IP address and User-Agent) to tell people from bots, and stays out of sight unless Cloudflare needs the visitor to tick a box. Cloudflare processes it for you to tell people from bots and, as its Turnstile Privacy Addendum says, for its own improvement of that detection. The widget hands the form a token, which the form sends to your site; your site's server sends that token and your secret key to Cloudflare (`https://challenges.cloudflare.com/turnstile/v0/siteverify`) to check it, and nothing else, not the visitor's IP address. The plugin stores neither the token nor anything Turnstile collects. We recommend mentioning spam protection by Cloudflare Turnstile in your site's privacy policy. [Cloudflare Website Terms of Use](https://www.cloudflare.com/website-terms/), [Cloudflare Privacy Policy](https://www.cloudflare.com/privacypolicy/) and its [Turnstile Privacy Addendum](https://www.cloudflare.com/turnstile-privacy-policy/).

== Terms of Service and Privacy Policy ==

* [Creator Terms of Service](https://gro.co/creator-tos)
* [Privacy Policy](https://gro.co/privacy)

== Contributors & Developers ==

"GRO" is open source software. The following people have contributed to this plugin.

Contributors: GRO Holdings, Inc | Engineering

= GRO form events =

When a GRO form submission succeeds, the form fires a bubbling DOM CustomEvent: "grocerslist:subscribed" from a signup, content gate or popup form, "grocerslist:saved" from a Save to Email form. Its detail carries eventId (that submission and no other), kind ("signup", "save-to-email", "content-gate" or "popup"), status (the word the route answered with, such as "subscribed" or "sent"), placement ("block", "shortcode", "gate" or "popup"), subscribe and optInShown (booleans), and formId, postId and recipeId (strings). When the form sends the visitor to another page afterwards, that page's address carries the same eventId as "gl_eid", so a thank-you page reporting the same conversion can be told apart from a second one.

The detail never carries the visitor's email address, raw or hashed, and nothing stands in for it: anything on the page can listen, including an analytics or advertising tag, and an address reaching one is against Google Analytics 4's and Meta's terms. That is about the event; a script on the page can still read the form's email field itself, which is its own doing and not the plugin's. Nothing fires at all for a submission caught by spam protection, one your site or GRO refused, or an answer the plugin could not read.

== Changelog ==

= 1.22.1 =
* Rebrand: Grocers List is now GRO.
= 1.23.0 =
* Update Mediavine ad-removal to not remove video players.
= 1.24.0 =
* Sales page generator for admins.
= 1.25.0 =
* Security updates.
= 1.26.0 =
* WP user removal and configurable badge icon for post gating.
= 1.27.0 =
* Suppress ads for paid members on WP Recipe Maker print pages.
= 1.28.0 =
* Server side CSS for gated-post lock icon.
= 1.29.0 =
* Expand server side CSS for gated-recipe-cards with lock icon.
= 1.30.0 =
* New GRO Form block: show the signup and Save to Email forms you set up in GRO, in your brand colors. Edits you make to a form in GRO show on your site automatically, usually within seconds — for a form inside a content gate, within about five minutes.
* New `[gro_form]` and `[gro_save_to_email]` shortcodes for your GRO forms. Both also work inside WP Recipe Maker recipe card templates.
* New GRO Content Gate block: hide everything below it, or only the blocks you put inside it (a recipe card, say), until the visitor subscribes through one of your GRO forms. Visitors see a blurred preview with the form on top, and what the gate hides is not in the page until they subscribe — except that WP Recipe Maker also publishes a recipe's ingredients and steps in the page's recipe data, which the gate's new switch can leave out.
* Page-cache friendly: the plugin clears known page caches (WP Rocket, W3 Total Cache, WP Super Cache, LiteSpeed Cache, SiteGround Optimizer, WP Fastest Cache, Breeze, WP Engine, Kinsta, Cache Enabler, WP-Optimize, Nginx Helper, Hummingbird, and Cloudflare, through Cloudflare's own plugin with its cache or APO switched on) when a form changes in GRO, when the plugin is activated and when it is updated. Updating to this version clears your page cache once. A CDN or host cache the plugin cannot reach — Bunny CDN, Rocket.net's edge, Cloudflare without its plugin — keeps the old form until its own cache lifetime ends; a developer can purge it from the `grocerslist_forms_invalidated` action.
* GRO forms keep showing from the plugin's saved copy while GRO is slow or unreachable, and the copy is refreshed after the page has been sent, so your pages don't wait on GRO.
* Spam protection and rate limits for GRO forms and the content gate.
* Optional email-consent checkbox on any GRO form, ticked to start with unless the form is set in GRO to start it unticked: on a signup form or a content gate it must be ticked to sign up; on a Save to Email form it stays an optional opt-in.
* A GRO form can send visitors to a page of your choice after they sign up (never from inside a content gate, which opens in place).
* With Advanced Tracking on in GRO, a GRO form submission hands the visitor's hashed email to your site's Raptive or Mediavine ad script, as GRO's links already do, unless the form shows the opt-in checkbox and the visitor leaves it unticked.
* GRO form fixes: filling in your email with browser autofill or paste is no longer refused as too quick; a blank or mistyped address is caught on the page before anything is sent; and when a form is rate-limited, the message now says about how long to wait.
* Only real sign-ups count: a form submission caught by spam protection, or an answer your site could not read (a firewall or a maintenance page answering for the plugin), no longer counts as a sign-up. The hidden anti-spam field now hides itself even where a performance plugin strips the form's stylesheet, and the sign-up event a GRO form fires for your analytics no longer carries the visitor's email address.
* New switch on the GRO Content Gate, off to start with: leave a gated recipe's ingredients and steps out of the page's recipe data while the gate is locked. The recipe keeps its name, picture, summary, rating, times and nutrition facts, so it can still show as a recipe in search results. Clear your page cache and CDN for the post after turning it on.
* Faster for returning subscribers: what a content gate reveals is now rendered once and reused for a few minutes instead of being rebuilt for every visit. Editing the post, or a WP Recipe Maker recipe inside the gate, shows up straight away.
* Requires PHP 7.4 or newer. Tested up to WordPress 7.1.
= 1.31.0 =
* New GRO Popup: turn on a Popup form in GRO and it shows on your site's pages, with nothing to add in WordPress.
* Posts for GRO Digests: the plugin sends your published posts, categories and tags to GRO so it can build Digest emails from your newest posts. Turn it off with "Send new posts to GRO" in the plugin's settings.
= 1.32.0 =
* Add custom image options to GRO Forms: a banner and your profile photo or logo, on your forms and your popup.
* GRO Popup: page rules can list up to 100 pages (was 50).
= 1.33.0 =
* GRO Forms keep their look on any theme, even with a CSS optimizer such as WP Rocket's Remove Unused CSS on.
* With brand colors off, a form's button now uses your site's default colors (or near-black and white), not your theme's button style.
* Breaking: the GRO form's submit button no longer carries the theme's `wp-block-button__link` / `wp-element-button` classes; custom CSS should target `.gl-form__submit` instead.
= 1.34.0 =
* Membership gifts: fans can buy a membership as a gift for someone else, delivered right away or on a date they pick, and the recipient redeems it from a link on your site. Gifting stays off until you turn it on in GRO.
* A member whose access is a gift can keep their membership before the gift ends, without being charged until it does.
* Fix: member sign-up, login and membership refresh no longer fail on WordPress 4.4 to 4.6.
* GRO Forms: a form's button colors now come from your GRO brand colors. Breaking: a `grocerslist_form_config` filter that set only `design.accentColor` must set `brand.accent` (and `brand.buttonText`) instead.
* GRO Forms: sharp corners on the form, the popup card and the content-gate card, when you turn them on in GRO.
= 1.34.1 =
* Fix: members-only gating, the membership bar and the join drawer work again on sites that minify, combine, defer or delay JavaScript with WP Rocket, LiteSpeed Cache, Autoptimize, Perfmatters or SiteGround Optimizer. These optimizers now leave GRO's membership scripts alone.
= 1.35.0 =
* GRO Forms spam protection: off until you turn it on, in GRO (Emails → Settings) or in the plugin's settings. Once it is on and GRO's check is available for your account, your GRO forms (signup, Save to Email, content gate and popup) check with Google reCAPTCHA that a person is signing up, with no keys to set up. Its script loads only once a visitor starts using a form, and a short notice under the form names reCAPTCHA. A scripted submission that leaves out the form's own timing value is now refused; a browser's plain form post, sent when JavaScript is off, still goes through.
* GRO Forms spam protection settings: a new Spam Protection section in the plugin's settings turns spam protection on or off for your GRO forms, or uses your own Google reCAPTCHA v3 or Cloudflare Turnstile keys instead of GRO's check, with a minimum score for reCAPTCHA v3. Your secret key stays on your site, and your forms keep GRO's check until both of your keys are saved.
= 1.35.1 =
* Fix: on sites that minify JavaScript with WP Rocket or WP Fastest Cache, GRO forms could keep running the previous release's script after a plugin update, so changes to the forms, such as spam protection's check, did not take effect until that cache was cleared. The form script now loads under a file name that changes whenever the script does, so those sites pick up the new one with the update.
