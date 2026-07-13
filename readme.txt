=== Contributor Résumé ===
Contributors: fernandot, ayudawp
Tags: contributor, resume, cv, profile, curriculum
Requires at least: 6.2
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Your WordPress.org contributor résumé — plugins, translations, photos, core props and more — in one beautiful, always-current block.

== Description ==

Contributor Résumé turns your WordPress.org contributions into a living résumé you can publish on your own site. Whether you build plugins and themes, translate, take photos, answer support questions, contribute to core or organize events, your profile deserves better than a bare link.

Type your WordPress.org username, check what we find, and publish your résumé page. That's it. No numeric IDs, no tokens, no code.

**One block, everything about you**

A single "Contributor Résumé" block (plus a `[contributor_resume]` shortcode) composes up to fifteen sections, each one you can turn on or off:

* Profile hero with avatar and real wordpress.org badges
* Recent impact (contributions over 30 days, 90 days and 12 months)
* Recent activity timeline
* Team focus (your share across Polyglots, Support, Core, Meta…)
* WordPress releases you were credited in
* Plugins and themes you published, with stats
* Photos from the WordPress Photo Directory (with a lightbox)
* Translations (locales, roles and project counts)
* Support forum activity
* Core credits by version
* Time commitment (hours per week)
* Bio and work history
* GitHub profile and top repositories (no token required)

**Fast by design: zero HTTP requests on the front end**

Your visitors never wait. All data is fetched once, cached locally as a snapshot, and refreshed in the background. A public page render performs no external requests at all, and if wordpress.org is ever slow or down, the last good data keeps showing instead of an error.

**Yours to style**

* Three skins: Modern, Classic (a printed-CV look) and Mono (a developer/terminal look)
* Light, dark or automatic (follows the visitor)
* Accent color (or inherit your theme's), corner radius, shadow, grid columns, compact layout
* Animated statistics that count up as they scroll into view, and hold still when the visitor prefers reduced motion
* Drag to reorder sections; choose what each section shows (for example, how many repos or grid items)
* A live preview in the settings, with desktop and mobile views
* Fully theme-overridable templates and documented CSS variables

**Good for people, search engines and AI**

A well-structured, always-current contributor page is proof of your work — for readers, for search, and increasingly for AI assistants that read structured pages.

== Installation ==

1. Install and activate the plugin.
2. Open Contributor Résumé from the account menu in the toolbar (top right), or from the Settings link next to the plugin on the Plugins screen.
3. Type your WordPress.org username (and, optionally, your GitHub username) and press "Check & build my résumé".
4. Press "Create my résumé page", or add the "Contributor Résumé" block (or the `[contributor_resume]` shortcode) to any page.

== Frequently Asked Questions ==

= Do I need an account, an API key or a token? =

No. Your WordPress.org username is enough. A GitHub token is optional and only raises the API rate limit if you ever hit it; the GitHub section works without one.

= Which data does it use, and is any visitor data sent anywhere? =

No visitor data is ever collected or sent. The plugin only reads your own public contribution data from official WordPress.org endpoints (the plugins, themes, core credits and Photo Directory APIs, your public profile page and support profile) and, if you add a GitHub username, the public GitHub API. Everything is cached locally: profiles and most sources for about a day, core credits of released versions permanently (they never change). Data is refreshed in the background, so the public page itself makes no external requests.

= Will it slow down my site? =

No. Front-end pages render from a local cache with zero external requests.

= Can I choose what to show? =

Yes. Every section can be toggled on or off and reordered, globally in the settings or per block. Sections like GitHub and the grids let you pick exactly what and how much to display.

= How do I restyle it from my theme? =

The block honors your theme's accent color and exposes CSS variables (prefixed `--cvr-`). You can also copy any template from the plugin's `templates/` folder to `your-theme/contributor-resume/` and edit it there.

= Does it work with the block editor and with classic themes? =

Both. Use the block in the editor and Site Editor, or the `[contributor_resume]` shortcode anywhere shortcodes run.

= Can I manage it from WP-CLI? =

Yes. `wp cresume refresh` rebuilds your résumé snapshot, `wp cresume status` shows the per-source cache state, and `wp cresume clear-cache` empties it (one source or all). Handy on staging or in scripted setups.

= What happens when I uninstall it? =

By default it cleans up after itself: its settings and cached data are removed when you delete the plugin. If you'd rather keep them for a future reinstall, enable "Keep settings and cached data when the plugin is deleted" in the Advanced settings first.

== Screenshots ==

1. A published contributor résumé: hero with badges, impact counters and contribution sections.
2. The one-field onboarding: type your username and see what we find, source by source.
3. The settings with the live preview, skins, colors and per-section options.
4. The Mono skin in dark mode.
5. The photo gallery with its lightbox.

== External services ==

Contributor Résumé builds your résumé from your own public contribution data on official WordPress.org endpoints and, optionally, GitHub. It only ever requests *your* public data, identified by the username(s) you configure. No visitor data is ever collected or sent, and public pages make no external requests at all: data is fetched in the background (when you run the check in the settings, on the scheduled refresh, or with WP-CLI) and then served from a local cache.

**WordPress.org** (operated by the WordPress Foundation)

Reads your public contributor data to build the résumé: your profile page (name, avatar, badges, impact, team focus, releases, translations, hours, bio and recent activity), the Plugins and Themes directories, the Core credits API, the Photo Directory and your support-forum profile.

* What is sent, and when: the WordPress.org username you configure, requested from your server when the résumé is first built and when it is refreshed in the background. As with any HTTP request, your site's IP address is visible to the service. No data about your visitors is sent.
* When a visitor views the page, their browser loads images (your avatar, plugin and theme icons, and your photos) directly from WordPress.org and Gravatar.
* Endpoints: https://profiles.wordpress.org/, https://api.wordpress.org/ (plugins, themes and core credits), https://wordpress.org/photos/ and https://wordpress.org/support/.
* Privacy policy: https://wordpress.org/about/privacy/

**Gravatar** (operated by Automattic Inc.)

Your WordPress.org profile avatar is hosted by Gravatar. The plugin stores the avatar URL that already appears on your public profile and outputs it as a normal image, so a visitor's browser loads it directly from Gravatar when viewing your résumé, the same mechanism WordPress uses to show Gravatar avatars in comments. The plugin sends no email address; the avatar is identified only by the hash already present in the public URL.

* Privacy policy: https://automattic.com/privacy/

**GitHub** (operated by GitHub, Inc.) — only when you add a GitHub username

Reads your public GitHub profile and your most-starred public repositories.

* What is sent, and when: your GitHub username, requested from your server when the GitHub section is built or refreshed. If you add an optional Personal Access Token in the advanced settings (only to raise GitHub's rate limit), it is sent to GitHub as an authorization header on those requests. The token is stored in your site and never exposed on the front end.
* When a visitor views the page, their browser loads your GitHub avatar directly from GitHub.
* Endpoint: https://api.github.com/
* Terms of Service: https://docs.github.com/site-policy/github-terms/github-terms-of-service
* Privacy statement: https://docs.github.com/site-policy/privacy-policies/github-privacy-statement

== Changelog ==

= 1.0.1 =
* Improved: The "Mono" style is now a stripped-down ASCII / terminal look — square hairline boxes, ASCII meters and markers — not just a monospace font.
* Improved: More logical default section order — Bio, Time commitment and Work now sit right after the profile hero.
* Improved: WordPress releases and Core credits now share a row (two columns) by default, since both are compact — less vertical space.
* Improved: The settings screen now lives in the toolbar account menu, with a Settings link on the Plugins screen and a "Go to settings" button in onboarding.
* Improved: New "Résumé page" section in the settings to pick or create the page that shows your résumé.
* Improved: The settings live preview now renders at a realistic desktop width and scales to fit, so it matches what a full-width page will show.
* Fix: Dark mode was unreadable on themes without a dark mode — the résumé no longer turns near-white on a light background. The default is now "Always light", and dark mode paints its own dark panel.
* Fix: The compact layout now tightens the whole résumé instead of hiding the plugin and theme card text.
* Fix: Even spacing between the settings boxes (some were nearly touching), a GitHub username placeholder, and a stray heading number removed.

= 1.0.0 =
* Initial release.
* One configurable "Contributor Résumé" block and a matching shortcode, with up to 15 sections.
* Data from official WordPress.org sources and the public GitHub API, cached locally with zero front-end HTTP requests (stale-while-revalidate).
* Three skins (Modern, Classic, Mono), light/dark/auto, accent color, radius, shadow, columns, compact layout.
* Animated count-up statistics that respect the visitor's reduced-motion preference.
* Per-section options, drag-to-reorder, and a live preview with desktop/mobile views in the settings.
* A "Data sources" panel in the settings, with per-source status, age and one-click re-check.
* Photo lightbox, theme-overridable templates, WP-CLI commands and full internationalization.

== Upgrade Notice ==

= 1.0.1 =
Fixes unreadable dark-mode text on light themes and a compact layout that hid content. Settings moved to the toolbar account menu, with a new résumé-page picker.

== Support ==

Need private support or custom development?

Do you need one-on-one help, priority troubleshooting, or a custom feature, integration, or tweak built specifically for your site? I offer private support and custom development. Just [contact me](mailto:contributor-resume@ayudawp.com) and tell me what you need.

Need help or have suggestions?

* [Official website](https://servicios.ayudawp.com/en/)
* [WordPress support forum](https://wordpress.org/support/plugin/contributor-resume/)
* [YouTube channel](https://www.youtube.com/AyudaWordPressES)
* [Documentation and tutorials](https://ayudawp.com)

Love the plugin? Please leave us a 5-star review and help spread the word!

== About AyudaWP ==

We are specialists in WordPress security, SEO, AI and performance optimization plugins. We create tools that solve real problems for WordPress site owners while maintaining the highest coding standards and accessibility requirements.
