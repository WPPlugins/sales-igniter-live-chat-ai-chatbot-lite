=== Sales Igniter Live Chat & AI Chatbot Lite ===
Contributors: salesigniter
Tags: live chat, chatbot, ai chatbot, chat, customer support
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.9
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Self-hosted live chat and AI chatbot. Chats stay in your WordPress database, with no account with us and no fee per agent.

== Description ==

Self-hosted live chat and AI chatbot for WordPress. Chats and contacts stay in your WordPress database: no account with us and no fee per agent. A full-screen team inbox for unlimited team members, and an AI chatbot that answers from your own pages, on your own AI key, and hands over to a person. A page view records nothing: a chat is recorded only when a visitor starts one.

= The chat on your website =

* A chat widget you style yourself: colours, texts, position, launcher and how it looks on phones.
* Questions before the chat, such as name, email, phone number and topic.
* A message form for when nobody can answer, also when a visitor asks for a person and nobody can take the chat. The message lands in your inbox and in the team's alert email.
* A rating after the chat.
* File attachments, up to your WordPress upload limit.
* Hide the chat on chosen pages or on phones.
* A chat terms line and consent choice. Do Not Track and Global Privacy Control are respected.

= A full-screen team inbox =

* Views for all chats, mine, AI, waiting, snoozed and resolved, plus saved views and search.
* Bulk actions, assign, take over and hand back, private notes, snooze, reminders and a check that stops two people answering at once.
* A command palette, a typing indicator, and "Here now" or "Left" on every chat.
* Saved replies, with no limit on how many.
* Contacts with profiles, merge, block, export and erase. A visitor is remembered on the same browser and, when logged in to WordPress, on any device.

= Your team =

* Unlimited team members, with presence and a maximum number of chats per person.
* Choose who answers: a person, the AI, or the message form, in the order you want.
* The AI can step in when nobody replies within the time you set.
* Round robin, live wait, reassign, office hours and holidays.
* Sound and browser alerts, and email alerts to the team when a chat waits too long or a visitor leaves a message.

= An AI chatbot on your own key =

* Works with the WordPress AI Client on WordPress 7.0 and newer (a new site that has a provider connected under Settings > Connectors starts on it), or on your own key with OpenRouter, Anthropic, OpenAI, Google or any compatible server.
* Streamed answers with links to the pages they came from, hand-over to a person, and your own tone, instructions and language.
* Answers from your own website: pages, posts, products, docs, downloads and any public post type, including pages made with page builders. There is no page limit.
* A monthly budget and a usage ledger, so you see what the AI costs and it stops when you say so.
* Personal details are masked before a question goes to the AI. A price guard and a link guard keep answers to what your pages say. When the AI doesn't know, it says so.
* Try it: ask the AI a question yourself before visitors do.

= Privacy =

A page view records nothing. The widget shows its launcher and makes no request, sets no cookie and keeps nothing in the browser, and Lite keeps no page views, location or device details. Opening the chat window only reads the opening hours, the team's public names and the chat terms; for a visitor who is not logged in, and has no earlier chat, that stores nothing.

Until a chat starts, only the visitor's own actions store anything, and only these:

* Withdraw in the chat terms stores that answer in a cookie (silc_terms). Nothing goes to the server.
* Agree in the chat terms stores the answer in that cookie too, and makes the visitor's chat device: a random token in a cookie (silc_vid), of which only the hash is kept in the database, with the answer and its time. One line goes into the audit log (the time and a hash of the network address, no name), and a short-lived counter keyed by that hash limits spam.
* For a visitor who is logged in to WordPress, opening the chat window makes the same chat device, so earlier chats are found on any of their devices.

When a visitor starts a chat, Lite stores what the chat needs: the device token in the cookie (only its hash is kept in the database), a second cookie with the answer to the chat terms, the chat's messages and files, the page the chat started on, and what the visitor typed in the questions or the message form. You choose how long chats, files, anonymous visitors, the audit log and the AI ledger are kept. Export and erase work from the contact screen and from WordPress's own privacy tools, and suggested privacy policy text is added for you.

= Live demo, documentation and links =

* [Try the live demo](https://salesigniterchat.com/live-demo/)
* [Sales Igniter Live Chat & AI Chatbot website](https://salesigniterchat.com/)
* [Documentation and setup guides](https://salesigniterchat.com/docs/)
* [AI chatbot guide](https://salesigniterchat.com/ai-chatbot/)
* [Full feature overview](https://salesigniterchat.com/features/)
* Running a rental or booking store? Plugs into [Sales Igniter Rentals & Bookings for WooCommerce](https://rentalbookingsoftware.com/woocommerce-bookings/) for live rental availability calendars and pricing in chat.

Support for Lite is on the WordPress.org forum.

= Separate paid plugin =

Sales Igniter also sells a separate paid plugin that installs next to this one. Lite stays free with no time limit and doesn't need it.

* **[Sales Igniter Live Chat & AI Chatbot](https://salesigniterchat.com/)** adds live visitors on a map, Seamless chat to email, and email to chat (what some call two-way email), proactive messages, routing rules, phone notifications, WebSocket realtime, more knowledge sources, and answer-quality tools for the AI.

The Upgrade screen in the plugin compares Lite and the paid plugin.

= Source code and build =

The compiled JavaScript and CSS bundles in `assets/build/` are built from the readable, unminified source files shipped in `assets/src/` using esbuild. To reproduce `assets/build/` from source:

1. Install Node.js (18 or newer) and run `npm install` in the plugin folder.
2. Run `npm run build` (which runs `node assets/src/build.mjs`).

The `vendor-prefixed/` folder ships our own GPL-2.0-or-later shared conversation library (`salesigniter/conversation-core`) alongside namespace-prefixed PHP packages needed at runtime (`psr/clock`, `psr/log` and `symfony/polyfill-mbstring`).

= Third-party libraries and fonts =

* **Preact** — MIT License (bundled in the visitor chat widget from `preact`).
* **Montserrat** — SIL Open Font License 1.1 (self-hosted variable font in the admin interface from `@fontsource-variable/montserrat`).
* **PSR Clock and PSR Log** — MIT License (`vendor-prefixed/psr/`).
* **Symfony Polyfill: Mbstring** — MIT License (`vendor-prefixed/symfony/polyfill-mbstring/`).

== Installation ==

1. Install the plugin from the Plugins screen, or upload the folder to `wp-content/plugins`, and activate it.
2. Open Live chat in the admin menu. The setup checklist walks you through the rest.
3. To turn on the AI, add a key from your AI provider under AI Chatbot > Keys and pick a model.

The chat works from the moment you activate the plugin. Give colleagues the Chat operator role in Users.

== Frequently Asked Questions ==

= Do I need an account with you? =

No. Everything runs in your WordPress site, and your chats stay in your database.

= What does the AI cost? =

You pay your AI provider directly, on your own key. We don't add anything. A monthly budget in the plugin stops the AI when you reach the amount you set.

= Does the plugin send email to visitors? =

No. When nobody is online, or a visitor asks for a person and nobody can take the chat, the chat asks for their email. Their question reaches your inbox and the team's alert email. Press Reply on the alert, or write to the address shown in the inbox, from your own mail app. Then mark the chat resolved.

= Is a chat lost when the visitor leaves the page? =

No. The chat carries on when the visitor moves to another page, and it is still there when they come back on the same browser. A reply written in the inbox shows up then.

= Does it work with caching plugins? =

Yes. The chat talks to WordPress through its REST API, so a cached page doesn't get in the way. The widget's scripts ask the common optimisation plugins to leave them alone.

= Can one install answer for several websites? =

No. Lite serves the website it is installed on.

= What happens to my data if I delete the plugin? =

It stays, unless you turned on "Delete all chat data when the plugin is deleted" in the settings. Then the plugin's tables, settings and files are removed.

= Is the plugin translated? =

The plugin ships in English and is ready for translation through [translate.wordpress.org](https://translate.wordpress.org/projects/wp-plugins/sales-igniter-live-chat-ai-chatbot-lite/), including the team inbox, settings screens and chat widget. What visitors read in the chat can also be customised directly under Widget, in any language.

== External services ==

The plugin connects to the services below only when you set them up or press the button named. The one exception is Gravatar, which WordPress loads by itself for team pictures on the admin screens. Visitors' browsers never call it. Nothing else is sent to us.

**AI provider.** You pick one provider, and it is used only while the AI is switched on. On WordPress 7.0 and newer the default for a new site is the WordPress AI Client: the plugin hands the question to the provider the site owner connected in WordPress, and holds no key for it. The providers below are called directly only when the owner chooses one of them and enters a key; a site that already has a key keeps it. The embeddings that make the search of your own pages smarter always use the owner's own key (an OpenRouter, OpenAI or compatible one), because the WordPress AI Client offers embeddings only from WordPress 7.2, and on a model the site owner names; without such a key the search is keyword-only. Each visitor question goes to it, along with the recent turns of the chat, excerpts from your own pages and your instructions. Your Try it tests go the same way, and the text of your pages goes to it for embeddings while they are indexed. Emails and phone numbers are masked first. When using OpenRouter, requests also send your site URL (`HTTP-Referer` header) and site title (`X-Title` header) for OpenRouter request attribution.

* OpenRouter (openrouter.ai): [terms](https://openrouter.ai/terms), [privacy](https://openrouter.ai/privacy)
* Anthropic (api.anthropic.com): [terms](https://www.anthropic.com/legal/commercial-terms), [privacy](https://www.anthropic.com/legal/privacy)
* OpenAI (api.openai.com): [terms](https://openai.com/policies/business-terms/), [privacy](https://openai.com/policies/privacy-policy/)
* Google Gemini (generativelanguage.googleapis.com): [terms](https://ai.google.dev/gemini-api/terms), [privacy](https://policies.google.com/privacy)
* A compatible AI server whose address you enter: your provider's terms apply.
* The WordPress AI Client on WordPress 7.0 and newer (Settings > Connectors): the terms of the provider you connected apply.

**Gravatar**, through WordPress itself. Team members' pictures on the admin screens. A hash of the team member's email address is sent. [Terms](https://wordpress.com/tos/), [privacy](https://automattic.com/privacy/).

**Google Analytics**, through your website's own gtag. Only if you turn on chat events, which are off by default. The event names chat_started and chat_lead are sent, never message text. [Terms](https://policies.google.com/terms), [privacy](https://policies.google.com/privacy).

**Sales Igniter mailing list.** The Upgrade screen has an optional form for how-to guides and news. The address typed into the form, together with a static plugin identifier (`source=live-chat-lite`), is sent to rentalbookingsoftware.com (Sales Igniter), only when an administrator presses "Join the list". The list is managed with Brevo, and every email has an unsubscribe link. Nothing is filled in for you. Sales Igniter: [terms](https://rentalbookingsoftware.com/terms-conditions/), [privacy](https://rentalbookingsoftware.com/privacy-policy/). Brevo: [terms](https://www.brevo.com/legal/termsofuse/), [privacy](https://www.brevo.com/legal/privacypolicy/).

Team alert emails go through WordPress's own `wp_mail`.

== Screenshots ==

1. Storefront chat widget with AI answers, source links and one-click hand-over to your team.
2. Full-screen team inbox with turn-state clarity, quick filters, private notes and visitor details.
3. AI Chatbot settings: connect your own API key or the WordPress AI Client, set a monthly budget and mask personal details.
4. Offline message form and Call me back request when nobody is online.
5. Website knowledge indexing, automatic re-indexing and page-builder content support.
6. Mobile-responsive visitor chat widget and mobile-ready team inbox.

== Changelog ==

= 1.0.9 =
* The chat's privacy text now says exactly what is stored before a chat starts (the readme, the suggested privacy policy text and the settings agree).
* A new site with a provider connected in WordPress (7.0 and newer) starts on the WordPress AI Client. Sites that already have their own key keep it.
* Every REST route has an explicit, readable permission check, and a visitor's browser can only reach its own chats. A visitor's browser no longer sees that a private note was added to its chat.
* The Live chat menu entry sits below the core items.

= 1.0.8 =
* Faster AI answers: a question's embedding is kept for ten minutes, and a short follow-up's two questions are embedded in one request instead of two.

= 1.0.7 =
* Inbox clarity: turn-state badges and quick filter pills show which chats need a reply versus waiting on the visitor, plus a row-snippet toggle in Inbox settings, a turn strip above the composer and a cleaner conversation header.
* The inbox, the settings screens and the chat widget can now be translated: every word the scripts show goes through WordPress's translation functions (the widget gets its words with the page, so no extra script loads for visitors).
* Phone numbers: ask for one before the chat (Settings › Routing and hours › Questions before the chat › Phone: off, optional, required when nobody is online, or required; off by default). Visitors pick their country code and the number is saved on the contact in international form (+15551234567). They can add or change it later with the phone button in the chat's header, and the message form has a phone field too. The number shows in the inbox sidebar and on the contact's profile, with a line under the field saying what it is used for.
* "Call me back" (Settings › Routing and hours › Phone numbers, off by default): when nobody can answer, the message form offers a call back with a good time to call. The request shows in the inbox (a Call back label, the number and the time, and "Only call-back requests" for saved views) and notifies the team until someone clicks Mark done. The AI never asks for phone numbers; when a visitor asks to be called, it hands the chat over.
* A phone number a visitor types in a chat is offered to the team as "Save to contact"; it is never saved on its own. Phone numbers an operator types on a contact are kept in international form when they read as one.
* AI answers on sites whose help docs cover several products (BetterDocs knowledge bases, such as one product for each shop platform): the AI works out which product the visitor uses, from what they write, the docs page they are on (a docs search limited to one knowledge base counts) or, with the Live Chat add-on, what they bought, and answers from that product's docs only. Each doc section the AI reads names its product. When the product isn't known and the answer depends on it, the AI asks which one first, and it helps someone who hasn't chosen yet pick one.
* Files in a chat: the AI reads text only, so it is now told when a visitor sends an image or a file. It no longer says a screenshot "didn't come through": it says the team can see it and asks the visitor to describe what it shows.

= 1.0.6 =
* Works with PHP 8.6 and WordPress 7.2: no deprecation notices from the plugin's REST routes, from files visitors send or from the shared chat core. For developers: `Controller::NAMESPACE` is now `Controller::REST_NAMESPACE` (still `silc/v1`), and the add-on contract version (`SILC_API_VERSION`) is 2.
* Ships together with Sales Igniter Live Chat & AI Chatbot 2.1.8, which is built on the same chat core. Next to version 2.1.7 or older of that plugin, this copy is switched off and the plugin runs the copy it includes. Nothing breaks.
* The "has waited 3 minutes for an answer" email to the team has its own switch: Email operators when a chat waits for an answer, in Settings › Notifications › Email alerts (on by default, as before). The email for a visitor who asks for a person keeps its own switch.

= 1.0.5 =
* Maintenance: built on the same shared chat core as the Live Chat add-on 2.1.7. Nothing changes in the chat.

= 1.0.4 =
* The inbox fits a phone: the open conversation gets most of the screen. The header is one row, with More for the actions and tags, the conversation list steps aside while a conversation is open, the reply box is one line with its tools beside Send, and the inbox stays above the on-screen keyboard.

= 1.0.3 =
* Inbox: the line under a reply keeps how it was sent and adds when the visitor saw it, with the day when they read it on a later day ("Seen 16 Nov"). Before, once the visitor opened the chat it said only "Seen". AI answers show when they were seen too.

= 1.0.2 =
* Notifications show the visitor's whole message: the browser notification and the "asked for a person" email keep its line breaks, and the "left a message" email no longer cuts a long message short. The reminder that a visitor has been waiting still shows the first words.
* Alert emails to your team are sent as plain text.

= 1.0.1 =
* The email to admins when the AI budget is reached now follows its setting (Notifications), and says it is sent once a month at most.
* The Upgrade screen no longer lists prices; the checkout shows the current price.
* Hooks for add-ons: the message that a person will still reply can be reworded per conversation, and add-ons learn who asked for a person.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.9 =
Clearer privacy text, the WordPress AI Client as the start for new sites, explicit REST permission checks, and a lower menu position.

= 1.0.8 =
Faster AI answers.

= 1.0.7 =
Translatable inbox, settings and widget scripts, visitor phone numbers and call-back requests, clearer inbox turn states and improved multi-product AI answers.

= 1.0.6 =
Works with PHP 8.6 and WordPress 7.2; the waiting email has its own switch.

= 1.0.5 =
Maintenance release: same chat, newer shared core.

= 1.0.4 =
The inbox fits a phone.

= 1.0.3 =
The inbox shows when the visitor saw your reply.

= 1.0.2 =
Notifications and alert emails show the visitor's whole message.

= 1.0.1 =
Small fixes: the AI budget email follows its setting, and the Upgrade screen lists no prices.

= 1.0.0 =
First release.
