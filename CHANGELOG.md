# Changelog

## 2.0.1

- Every database query now goes directly through $wpdb->prepare(), with one placeholder per value, list item, table and column.
- Fix: the hourly limits on client responses and uploads now count saved rows in the site timezone.

## 2.0.0

- Added guided setup, interactive workspace, task views, private notes, visual templates, manager billing and portal layout controls.
- Added monthly comparisons, scheduled report links and validation for supported Office documents.
- Improved query reuse and report visibility. Existing locked reports are preserved.

## 1.6.0

- New dashboard, searchable client cards, guided setup and grouped workspace navigation.
- Restrict global activity to managers and portal actions to public waiting tasks.
- Validate template keys and values. Check file contents before uploading or migrating. Private uploads now accept PDF, JPG, PNG, WebP, GIF, plain text and CSV only. Unsupported legacy files stay in place.

## 1.5.3

- Client files are now stored in the plugin's own folder inside uploads, with random folder and file names and deny rules. Files from an earlier version are moved there, and an original is deleted only after its copy is verified.
- Client files are private media items, so they no longer appear in the public media REST list and never get a public URL.
- The storage folder setting is removed. The storage check runs only when you press the button in Tools.
- Activation creates no folders and sends no requests.
- The "Powered by" line on client pages is now optional and off by default.
- Every submitted value is sanitized when it is read, and imported JSON is sanitized before it is saved.
- Fix: JSON import was refused by the WordPress file type check. Import files are now read from the temporary folder and never copied to uploads.
- The longer PHP time limit applies only to a Telegram file download.
- Storage notices appear only on the plugin's own screens.
- Fix: the KPI charts in the admin client workspace are drawn again.
- Updated Chart.js to 4.6.3 and chartjs-plugin-annotation to 3.1.0.

## 1.5.2

- Security: a team member can no longer change phases, tasks, KPIs, updates, budgets or portal links of a client that is not assigned to them by sending another client's item id.
- Security: a client can no longer download a file attached to an internal task or internal note.
- Security: an internal note is always internal, even when the form sent "public".
- Security: team members can only undo their own actions on their own clients. Locked monthly reports can no longer be removed through undo.
- Telegram: the bot answers only in private chats, pairing codes are limited to 5 tries per 15 minutes, and a re-delivered update is never processed twice.
- REST: project, phase and task ids are checked against the client, and a batch is limited to 1000 readings.
- Feedback is always stored for the current month.
- Uninstall now also removes the client responses table, every plugin option and transient, the Telegram webhook, the private client files and every scheduled event.
- Telegram: revoking or regenerating a portal link from the bot now asks for confirmation first.
- Telegram: on servers that support it (PHP-FPM, LiteSpeed) the webhook answers Telegram at once and finishes the work afterwards, so slow steps such as file downloads no longer cause retries.
- Integration tests for permissions, portal privacy, the REST API and the Telegram bot.
- Fix: the portal dark-mode button now works on light themes, with an accent colour that stays readable on the dark background.
- Portal pages now load their styles and scripts through the WordPress style and script APIs, and every chart, icon and badge built by the plugin passes through wp_kses() before output.
- Tested with WordPress 7.2.

## 1.5.1

- Client files are stored outside the site root by default, so a direct request cannot reach them even when the web server ignores .htaccess. The folder is configurable in Settings.
- A storage self-check runs on activation and from Tools: it writes a probe file and fetches it over the site's own address, then warns in the admin when the folder is reachable.
- Files an earlier build stored inside uploads are moved on upgrade, and the old copies are removed.
- Version 1.5.0.

## 1.5.0

- Clients can send files from a waiting item in the portal: PDF, images, Word, Excel, CSV, text and zip, up to the size you set in Settings.
- Files are stored outside the public library in a per-client random directory, served only through the plugin after an ownership check, and listed on the task for the team.
- The team is notified once when a client sends a file.
- White-label: set the platform name and logo shown in the portal footer, the before/after page and the client emails, and an accent colour for clients that have none of their own. Contrast is still checked per theme.
- A Today screen: what is due, what is late, who is waiting on a client and for how long, clients that went quiet, and what clients did today, with a command bar that searches clients, tasks and KPIs from Ctrl+K or /.
- The Cairo Arabic font is bundled with the plugin, so Arabic text renders the same on every site without a font CDN.

## 1.4.1

- Month names in the monthly wins card, the before/after page, the monthly report and the weekly email subject come from the plugin's own translations, so they stay localised even when the site has no core language pack installed.
- The weekly email subject uses a readable localised date instead of a numeric one.

## 1.4.0

- Clients can answer a waiting item from the portal: done, or needs clarification with a comment of up to 500 characters. The answer is logged, the task moves, and the team is notified once.
- Portal engagement: the last open per client and a 30 day view sparkline on the dashboard and the client screen, with a green, amber or red chip.
- One daily summary alert when clients have not opened the portal for longer than the threshold you set, plus the same list in the daily digest.
- A monthly wins card built by rules from stored tasks, phases and KPI readings, with a before and after table.
- A read only before and after page behind its own revocable link, with an option to hide absolute values and show percentages only.
- An automatic weekly client email, off by default per client, sent on the day and hour you choose.

## 1.3.0

- The primary result now leads the portal as a full width chart with its value, change and target in one card.
- Every KPI card carries a sparkline of its readings next to the change chip.
- The phase card shows a progress ring and a doughnut of task statuses with the counts.
- Budget adds planned versus spent bars and the remaining balance beside the table.
- Section icons, a larger heading scale and one spacing rhythm across the four themes.
- Nothing is faded to show state: every label meets WCAG AA against the surface it sits on, and the contrast panel now checks four component states in each theme as well.

## 1.2.0

- Four portal themes with their own layout and typography: Cards, Midnight, Editorial and Bold blocks.
- Theme picker on the client screen with a live preview of that client's own data, and a default theme for new clients in Settings.
- Per-client brand colour, accent colour and logo, applied to every theme through CSS custom properties.
- WCAG AA contrast check in the admin, with a warning when a colour pair fails.
- The logo is printed on the report, and a square logo becomes the home-screen icon.

## 1.1.1

- Demo client seeds Arabic copy, a current task, and tasks in every lane.
- An existing demo client is rebuilt in the current shape on upgrade, keeping its link.
- Percentages keep the sign in front in RTL text.
- Demo titles stored as slugs by an earlier build are repaired on upgrade.
- The portal no longer scrolls sideways on a phone.

## 1.1.0

- Complete Arabic translation (842 strings) that loads without a WordPress language pack.
- REST KPI readings accept a bare JSON array as well as a readings object.
- Plugin Check clean: every error fixed.

## 1.0.0

- First release: clients, projects, phases, board, KPIs, events, budget, updates, access links, monthly reports, feedback, case studies, Telegram bot, REST API, export and import, privacy tools, Arabic translation.
