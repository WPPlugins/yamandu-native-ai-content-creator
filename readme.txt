=== Yamandu Native AI Content Creator – AI Writer, Image Generator & Alt Text ===
Contributors: redepiabanha
Tags: ai content, ai writer, image generator, alt text, openai
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.4.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI writer, image generator, and alt text generator for WordPress with Gemini, OpenAI, Claude, Media Library workflows, SEO and accessibility.

== Description ==

Yamandu Native AI Content Creator adds practical AI writing, image generation, image titles, and alt text generation to native WordPress workflows. It is built for publishers, agencies, marketing teams, and site owners who want faster content production without moving editorial work into a separate platform.

Use Yamandu to generate post text in the editor, create images from prompts, improve image alt text for accessibility and image SEO, and organize media with useful attachment titles. The plugin works inside familiar WordPress screens: Gutenberg, Classic Editor, the Media Library, attachment edit screens, row actions, bulk actions, and the Yamandu settings page.

Yamandu supports the WordPress AI Client and Connectors when available. Compatible WordPress installations from 7.0 on can use providers configured in `Settings -> Connectors`, including Google/Gemini, OpenAI, and Anthropic/Claude through their connector integrations. For older WordPress environments or sites not using connectors, the legacy direct Gemini API integration remains available as a fallback.

= AI content creation inside WordPress =

Yamandu focuses on the editorial tasks that WordPress teams repeat every day:

* Generate AI post text from editorial prompts.
* Insert generated text into Gutenberg or Classic Editor workflows.
* Create AI-generated images and save them to the WordPress Media Library.
* Generate image alt text for accessibility and image SEO.
* Generate image attachment titles for cleaner media organization.
* Process selected images with Media Library bulk actions.
* Regenerate metadata intentionally when a replacement is needed.

= Why Yamandu is different =

Many WordPress AI plugins focus only on chat, only on alt text, only on filename-based image attributes, or only on a separate content platform. Yamandu combines AI writing, AI image generation, and native image metadata workflows in a focused plugin designed for professional publishing.

Core advantages:

* Native WordPress integration instead of a separate writing dashboard.
* AI writer tools for the post editor.
* AI image generator for the Media Library.
* AI alt text generator for existing image attachments.
* Image title generation for better media organization.
* Bulk image metadata generation from the Media Library list view.
* Model preferences for text, titles, excerpts, image metadata, and image generation.
* WordPress Connectors support when available.
* Legacy Gemini API fallback for older environments.
* Explicit administrator consent before external AI requests are allowed.
* Generated metadata stored in native WordPress fields.
* Focused SEO and accessibility benefits without replacing a full SEO plugin.

= Supported AI provider workflows =

When WordPress AI Client and Connectors are available, Yamandu can use compatible providers configured in WordPress:

* Google Gemini models for text generation and image understanding.
* Google Nano Banana image models for image generation.
* OpenAI GPT models for text generation and image understanding when available through Connectors.
* OpenAI GPT Image models for image generation when available through Connectors.
* Anthropic Claude models for text generation and image understanding when available through the WordPress Anthropic connector.

When Connectors are not available or not configured, Yamandu can continue using the legacy direct Gemini API integration configured in `Native AI -> Yamandu`.

= Model preferences =

Yamandu lets administrators choose model preferences for the main generation tasks:

* Editorial text model.
* Title model.
* Excerpt model.
* Image metadata model.
* Image generation model.

The available options depend on the providers connected in WordPress. If a compatible model is not selected, Yamandu can use the automatic recommended option.

Version 1.4.0 supports current documented and newly discovered connector models; an unverified catalog suggestion still requires provider access. The reference catalog includes Gemini 4 and Nano Banana 3, GPT-6.2 and GPT Image 2.6, and current Claude Fable/Opus/Sonnet/Haiku models. Deprecated Imagen 4 endpoints are no longer offered.

= Built for control =

Yamandu does not treat AI as invisible background automation. Administrators control whether third-party requests are enabled, which provider path is used, which model preferences are selected, and when metadata should be generated or regenerated.

This matters for real editorial operations. AI can speed up drafting, image creation, alt text, and media organization, but teams still need human review, predictable settings, and clear control over external processing.

== Installation ==

1. Install and activate Yamandu Native AI Content Creator.
2. Open `Native AI -> Yamandu`.
3. Enable third-party requests only if the site administrator agrees to send selected content to the configured AI provider.
4. If your site has WordPress AI Client and Connectors, configure a compatible provider in `Settings -> Connectors`.
5. Return to `Native AI -> Yamandu`, choose model preferences if available, and save changes.
6. If Connectors are not available, create a Gemini API key, enter it in the legacy API settings, save, validate the key, and choose the legacy Gemini model options.
7. Use the post editor or Media Library actions to generate text, images, image titles, and alt text.

== External Services ==

Yamandu connects to external AI services only after an administrator enables third-party requests in the plugin settings and configures either a WordPress AI connector or the legacy Gemini API key.

Depending on the enabled workflow, data sent to an AI provider may include text prompts, selected post text, draft instructions, image prompts, selected image file content, image URLs or file data, filenames, existing image metadata, site language information, and generation settings.

Requests are made only when an authorized administrator or editor triggers generation through the post editor, Media Library, attachment edit screen, row actions, bulk actions, or image creation interface.

Services that may be used depending on configuration:

* Google Gemini API and related Google AI services: https://ai.google.dev/
* Google AI terms: https://ai.google.dev/gemini-api/terms
* Google Privacy Policy: https://policies.google.com/privacy
* OpenAI API, when configured through WordPress Connectors: https://platform.openai.com/docs
* OpenAI Terms of Use: https://openai.com/policies/terms-of-use
* OpenAI Privacy Policy: https://openai.com/policies/privacy-policy
* Anthropic Claude API, when configured through the WordPress Anthropic connector: https://docs.anthropic.com/
* Anthropic Commercial Terms: https://www.anthropic.com/legal/commercial-terms
* Anthropic Privacy Policy: https://www.anthropic.com/legal/privacy

When Yamandu uses WordPress AI Client and Connectors, provider credentials are managed by WordPress and the corresponding connector/provider plugin. When Yamandu uses the legacy fallback, the Gemini API key is entered directly in `Native AI -> Yamandu`.

== Frequently Asked Questions ==

= What does Yamandu Native AI Content Creator do? =

Yamandu helps WordPress teams generate AI post text, create images, and produce image titles and alt text from native WordPress workflows.

= Does Yamandu work with Gutenberg? =

Yes. Yamandu includes prompt-based AI writing support for Gutenberg and also supports Classic Editor workflows.

= Can Yamandu generate images inside WordPress? =

Yes. The plugin can create images from prompts and save the generated files directly to the WordPress Media Library.

= Can Yamandu generate alt text for existing images? =

Yes. Yamandu can generate image alt text for WordPress image attachments to support accessibility and image SEO.

= Can Yamandu generate media titles? =

Yes. The plugin can generate attachment titles to improve media organization and metadata quality.

= Does Yamandu support bulk processing? =

Yes. Selected images can be processed through Media Library bulk actions, which helps teams improve metadata across multiple attachments more efficiently.

= Will Yamandu overwrite existing metadata? =

Standard generation can respect existing fields. AI buttons and explicit regeneration actions are intentional replacement workflows and may overwrite eligible fields according to the selected behavior.

= Does Yamandu require WordPress 7.0? =

No. Yamandu keeps compatibility with older WordPress environments through the legacy Gemini API fallback. WordPress AI Client and Connectors are used when available.

= Does Yamandu support OpenAI? =

Yes, when OpenAI is available through WordPress AI Client and Connectors. Yamandu does not add a separate OpenAI API key screen; provider credentials are managed through WordPress Connectors.

= Does Yamandu support Gemini? =

Yes. Yamandu supports Google AI Studio API for Gemini through WordPress Connectors when available and also keeps the legacy direct Gemini API fallback.

= Does Yamandu support Claude? =

Yes. On WordPress installations with AI Client and Connectors support, configure the official Anthropic provider/connector in `Settings -> Connectors`. Yamandu can then use compatible Claude models for writing and image-understanding tasks. Claude is not offered as an image-output model because the supported Claude models return text rather than generated image files.

= Does Yamandu replace a full SEO plugin? =

No. Yamandu focuses on AI-assisted content creation, image generation, image titles, and alt text. It is designed to complement SEO plugins rather than replace broader SEO, schema, analytics, or technical optimization tools.

= What happens when the plugin is uninstalled? =

By default, uninstall preserves plugin data. Administrators can enable data removal on uninstall in the settings page.

== Changelog ==

= 1.4.1 =
* Refine shared readability guidance and detect incomplete editorial placeholders without forcing transition quotas.
* Correct WordPress AI Client message-part extraction and bounded Gemini structured output recovery.
* Fix draft generation when AI connectors return malformed JSON and retry recoverable format errors once while respecting explicit model preferences.
* Preserve HTML quotations and punctuation during JSON decoding and reject incomplete structured drafts.

= 1.4.0 =
* Updated WordPress 7.2 compatibility metadata and current AI model references.
* Refined editorial guidance for factual accuracy, natural language and informative opening paragraphs.
* Preserved existing draft, taxonomy, image and integration workflows.
* Unified the Native AI administration menu and header and refined punctuation and isolated, accurately attributed semantic quotations in separate paragraphs.

= 1.3.3 =

* Recover bounded missing-candidate responses from the Google WordPress connector without overriding explicitly chosen models, timeouts, or safety/rate limits.
* Detect blocked or empty direct-Gemini image output and retry only potentially recoverable missing-image responses.

= 1.3.2 =

* Gemini 3.5 Flash is retired from suggestions and fallback, also saved selections migrate to Gemini 3.6 Flash without affecting Flash-Lite.
* Fresh model-discovery cache and filtered provider model listings prevent deprecated Gemini choices from returning.

= 1.3.1 =

* Readability refinement for active voice, meaningful transitions, shorter sentences and paragraphs, and well-distributed subheadings in Yoast-aware editorial prompts.
* Check substantial articles before delivery and optionally perform one time-bounded improvement pass and also retain the original draft if the revision fails or damages source fidelity.
* Protect source links, dates, numbers, quotations, headings and existing publishing workflows during readability revisions.
* Remove undefined-context PHP notices from the native post-text generator to protect AJAX responses.
* Add a scoped HTTP compatibility safeguard for Google generateContent while keep unrelated requests unaffected.
* Prevent repeated model attempts for non-recoverable errors, including authentication, rate limits, and timeouts and make network timeout messages actionable.
* Added all text/image-capable models reported by connected providers, with documented models suggested when a connector catalog is outdated.
* Preserved manual selections, honored direct Gemini selections in Pro and verified returned model identity where the WordPress AI Client exposes it.
* Fixed direct generation using Nano Banana 2.1 instead of silently switching to Nano Banana 2.
* Preserved legacy API fallback for automatic selection without silently replacing manually selected connector models.

= 1.3.0 =
* Gemini 3+ request compatibility: deprecated sampling fields are omitted and legacy thinking budgets are normalized to supported reasoning levels when explicitly present. Gemini 2.5 behavior remains unchanged.
* Curated October 2026 official model catalog for Gemini, OpenAI, Anthropic and supported image generation. Existing saved selections remain intact.
* External editorial links in generated post HTML now open in a new tab with noopener and noreferrer. Internal and non-HTTP links are unchanged.
* Reader-first, evidence-led prompting and a more considerate dismissible review/add-on request.

= 1.2.0 =

* Added Anthropic/Claude support through the native WordPress AI Client and Anthropic connector.
* Added provider compatibility handling for Claude models that do not accept non-default sampling temperature.
* Refreshed OpenAI connector choices to GPT-5.6 Sol, GPT-5.6 Terra, GPT-5.6 Luna, and GPT Image 2.
* Refreshed Google Gemini models to current production endpoints, including Gemini 3.7 Flash and Nano Banana 2 / Nano Banana 2 Lite.
* Removed retired Imagen 4 endpoint IDs and migrated the legacy image-generation default to Gemini 3.1 Flash Image.

= 1.1.2 =
* Added packaged translation files and refreshed translation templates.

= 1.1.1 =
* Added WordPress AI Client and Connectors support as the preferred integration path when available.
* Added connector-based model preferences for editorial text, titles, excerpts, image metadata, and image generation.
* Added connector-compatible support for Google AI Studio and OpenAI providers while preserving the legacy Gemini API fallback.
* Improved model lists for connected providers and image generation workflows.

= 1.0.3 =
* Reduced background activity in the post editor to improve Classic Editor and Gutenberg responsiveness.
* Kept the text and image generators available without running Media Library watchers on regular writing screens.
* Improved compatibility behavior when Yamandu Pro is active.

= 1.0.2 =
* Saved AI-generated images as WebP files in the Media Library without changing the image prompt sent to the AI provider.
* Improved Classic Editor and Gutenberg reliability for text generation, image prompt generation, and long-running AI requests.
* Added a WordPress.org-friendly request for honest feedback after real plugin use.

= 1.0.1 =
* Removed the legacy external visual-analysis API requirement from image metadata generation.
* Updated image understanding to use Gemini directly when generating title and alt text.
* Updated Google AI model names and available model options to match current official Gemini and Imagen model IDs.
* Hardened post editor behavior to avoid unnecessary background activity while preserving WordPress Heartbeat and autosave.

= 1.0.0 =
* Initial release.
