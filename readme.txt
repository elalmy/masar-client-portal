=== Masar – Client Portal ===
Contributors: elalmy111
Donate link: https://ahmed-abdelhamed.com/masar-client-portal
Tags: client portal, project management, kpi, agency, arabic
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A private client portal, project board, KPI tracker and monthly report archive for small agencies and freelancers. Free, no account, no upsell.

== Description ==

**Show every client what you did, what you are doing now, what comes next and what is waiting on them, with before/after KPI results, from one private link.**

**Masar – Client Portal** (**مَسار – بوابة العملاء**) gives every client a private link to a portal that shows the plan, the current task, KPI charts, the budget, monthly reports, updates and a feedback form. You run the work from the WordPress admin or from a Telegram bot.

Built for marketers, media buyers, SEO specialists and agencies in **Egypt, Saudi Arabia and MENA**, with a native **Arabic (RTL)** interface and full **English (LTR)** support.

= المميزات الرئيسية (بالعربية) =

* **بوابة خاصة لكل عميل برابط سري:** العميل يشوف خطة الشغل، اللي اتعمل، اللي شغالين عليه دلوقتي، والخطوة الجاية، من غير ما يعمل حساب. وتقدر تحط باسورد وتاريخ انتهاء للرابط وتلغيه في أي وقت.
* **"مستني منك":** قائمة بالحاجات المطلوبة من العميل مع عداد أيام، والعميل يقدر يرد أو يرفع الملف المطلوب من البوابة نفسها.
* **مؤشرات أداء (KPIs) قبل وبعد:** خط الأساس والهدف والقراءات ورسم بياني فيه الأحداث المهمة وتوقع لنهاية الشهر، مع مراعاة اتجاه المؤشر (انخفاض تكلفة العميل = أخضر).
* **لوحة مهام الآن / التالي / لاحقاً:** سحب وإفلات، مهام متكررة، فصل المهام الداخلية عن العامة، وتمييز طلبات التعديل خارج نطاق الباقة.
* **تقارير شهرية مقفولة:** التقرير بيتحفظ نسخة ثابتة ومش بيتغير بعد ما تبعته، وجاهز للطباعة أو الحفظ PDF.
* **إدارة كاملة من تليجرام:** أضف مهام وقراءات وتحديثات، وعلّم المهام كمنتهية، وارفع ملفات، كل ده من البوت.
* **فريق عمل بصلاحيات:** كل عضو يشوف العملاء المتعيّن عليهم بس، في لوحة التحكم وفي البوت وفي الـ API.
* **مجانية بالكامل:** بدون نسخة مدفوعة، بدون ترخيص، بدون تتبع، وبدون ذكاء اصطناعي.

* إنشاء العميل في خطوات، مع اختيار الخدمة والهدف والميزانية وتخصيص الهوية.
* عرض المهام على اللوحة والتقويم والخط الزمني والقائمة، مع أولويات ومهام فرعية وتعليقات خاصة.
* ترتيب أقسام البوابة، ومقارنة نتائج الشهور، وحساب العائد وتكلفة العميل والتحويل.
* حسابات شهرية للمدير تشمل الأتعاب والمصروفات والتجديد وطباعة الفاتورة.

= Key Features (English) =

* Guided onboarding with a sample preview, quick actions, task and renewal alerts, a night mode and client progress charts.
* Board, list, monthly calendar and timeline views. Edit tasks in a drawer, manage priorities, checklists, team notes and private uploads.
* Ten starter plans and a visual template editor. Reorder or hide sections in each portal.
* Manager-only service fees, balances, expenses, renewal dates and printable invoices. Use the browser print dialog to save a PDF.
* Compare monthly KPIs, ROAS, CPL and CPA using recorded results and same-currency spend. Managers can enable monthly report links by email for active clients with a valid portal link. Delivery depends on WP-Cron and site email.
* Drafts for new clients and updates stay in the current browser tab until submission or dismissal. Private uploads support images, PDF, CSV, text and a restricted subset of DOCX/XLSX with PHP ZipArchive and DOM. Legacy binary Office files, macros and general ZIP archives are not supported.

* Clients, projects, phases and a Now / Next / Later board with drag and drop, task statuses (planned, in progress, waiting on client, done) and a "working on now" flag.
* Recurring tasks that recreate themselves when completed.
* KPIs with a baseline, a target, readings, a chart with annotations and a projection to the end of the month.
* CSV import for KPI readings.
* Monthly reports that are snapshotted and locked, so a month never changes after you send it.
* A token based client portal with optional password, noindex headers, an internal/public split and a view log that stores only a hashed IP.
* NPS feedback and a case study builder that publishes an anonymized public page.
* A Telegram bot for /today, /done, /kpi, /update and more, plus file upload straight onto a task.
* A REST API with scoped keys.
* JSON export and import, a demo client, and a privacy exporter and eraser.

**Free, always**

No paid tier, no license key, no trial, no account, no telemetry, no AI calls. Everything in this plugin is free and works offline apart from the Telegram integration you choose to configure.

**Arabic first**

The plugin ships with a complete Arabic translation and the portal is built for right to left reading. Numbers can be shown as Arabic-Indic digits.

= Documentation, Support & Author =

Developed and maintained by **[Ahmed Abdelhamed](https://ahmed-abdelhamed.com/)** (**أحمد عبدالحميد**), specializing in WordPress engineering, marketing automation and Arabic client-facing tools.

* Official Plugin Page & Arabic Guide: [Masar – Client Portal Documentation](https://ahmed-abdelhamed.com/masar-client-portal)
* Developer Website: [ahmed-abdelhamed.com](https://ahmed-abdelhamed.com/)

== External services ==

This plugin connects to the Telegram Bot API only when you configure a bot token on the Masar → Telegram Bot screen.

* What is sent: the bot token you save, and the messages, commands and files you send to the bot. The plugin also calls getMe, setWebhook, setMyCommands and, in polling mode, getUpdates.
* Where it goes: https://api.telegram.org, operated by Telegram.
* Terms of service: https://telegram.org/tos
* Privacy policy: https://telegram.org/privacy

No other external service is contacted. Chart.js 4.6.3 ([source](https://github.com/chartjs/Chart.js)) and chartjs-plugin-annotation 3.1.0 ([source](https://github.com/chartjs/chartjs-plugin-annotation)) are bundled locally, no CDN.

== Installation ==

1. Upload the `masar-client-portal` folder to `/wp-content/plugins/`, or upload the zip through Plugins → Add New.
2. Activate the plugin. The database tables, the team member role and ten starter templates are created.
3. Open Masar → Settings and choose the portal base, language, number style and digest time.
4. Create a client, apply a template, then create an access link and send it to the client.
5. Optional: open Masar → Telegram Bot, paste a bot token from @BotFather, save, then send the pairing code to your bot.

== Frequently Asked Questions ==

= Does the client need an account? =

No. A client opens a long random link. You can add a password to the link, set an expiry, and revoke it at any time.

= Can I hide internal work from the client? =

Yes. Every task and update is public or internal. The portal only ever reads public rows.

= What happens when I lock a month? =

The report for that month is stored as a snapshot and cannot be changed afterwards, so the numbers you sent stay the numbers the client sees.

= Does it work without the Telegram bot? =

Yes. The bot is optional. Every feature is also in the admin and the portal.

= Is my data sent anywhere? =

Only to Telegram, and only if you configure a bot. Everything else stays in your WordPress database.

= How do I push KPI readings from n8n, Make or Google Apps Script? =

Create a key on Masar → API Keys with the `kpi_write` scope. The key is shown once. Send it in the `X-Masar-Key` header.

Batch readings (upsert by date, so sending the same date twice updates it):

`POST /wp-json/masar/v1/kpis/12/readings`
`{"readings":[{"date":"2026-12-01","value":1520},{"date":"2026-12-02","value":1610}]}`

A single reading: `{"date":"2026-12-03","value":1700}`

Create a task (`task_write` scope):

`POST /wp-json/masar/v1/tasks`
`{"client_id":3,"title":"Launch retargeting","lane":"now","visibility":"public","due_date":"2026-12-15"}`

Other endpoints: `GET /clients`, `GET /clients/{id}/tasks?status=done`, `PATCH /tasks/{id}`, `POST /updates`, `POST /events`. A key can be limited to one client. A missing, invalid or revoked key returns 401 or 403.

= Where are client files stored? =

In `wp-content/uploads/masar-client-portal/`. Each client has a folder with a random name, each file gets a random name, and the folder carries deny rules for Apache, LiteSpeed and IIS. Files are sent to the browser by the plugin only after it checks who is asking, and they are kept out of the public media REST list.

Nginx ignores `.htaccess` files, so on Nginx ask your host to add this rule:

`location ^~ /wp-content/uploads/masar-client-portal/ { deny all; }`

Tools → Check storage now tells you whether your server blocks direct requests.

= Does the plugin show a credit on the client pages? =

No. A "Powered by" line with your own name is available in Settings and is off by default.

== Screenshots ==

1. Dashboard with activity, progress and shortcuts.
2. Guided client setup.
3. Client task board.
4. Visual template editor.
5. Monthly service fees and invoicing.
6. Marketing results and report controls.
7. Client portal with project milestones.
8. Mobile portal.

== Changelog ==

= 2.0.1 =
* Every database query now goes directly through $wpdb->prepare(), with one placeholder per value, list item, table and column.
* Fix: the hourly limits on client responses and uploads now count saved rows in the site timezone.

= 2.0.0 =
* Added guided setup, interactive workspace, task views, private notes, visual templates, manager billing and portal layout controls.
* Added monthly comparisons, scheduled report links and validation for supported Office documents.
* Improved query reuse and report visibility. Existing locked reports are preserved.

= 1.6.0 =
* New dashboard, searchable client cards, guided setup and grouped workspace navigation.
* Restrict global activity to managers and portal actions to public waiting tasks.
* Validate template keys and values. Check file contents before uploading or migrating. Private uploads now accept PDF, JPG, PNG, WebP, GIF, plain text and CSV only. Unsupported legacy files stay in place.
 
= 1.5.3 =
* Client files are now stored in the plugin's own folder inside uploads, with random folder and file names and deny rules. Files from an earlier version are moved there, and an original is deleted only after its copy is verified.
* Client files are private media items, so they no longer appear in the public media REST list and never get a public URL.
* The storage folder setting is removed. The storage check runs only when you press the button in Tools.
* Activation creates no folders and sends no requests.
* The "Powered by" line on client pages is now optional and off by default.
* Every submitted value is sanitized when it is read, and imported JSON is sanitized before it is saved.
* Fix: JSON import was refused by the WordPress file type check. Import files are now read from the temporary folder and never copied to uploads.
* The longer PHP time limit applies only to a Telegram file download.
* Storage notices appear only on the plugin's own screens.
* Fix: the KPI charts in the admin client workspace are drawn again.
* Updated Chart.js to 4.6.3 and chartjs-plugin-annotation to 3.1.0.

= 1.5.2 =
* Security: a team member can no longer change phases, tasks, KPIs, updates, budgets or portal links of a client that is not assigned to them by sending another client's item id.
* Security: a client can no longer download a file attached to an internal task or internal note.
* Security: an internal note is always internal, even when the form sent "public".
* Security: team members can only undo their own actions on their own clients. Locked monthly reports can no longer be removed through undo.
* Telegram: the bot answers only in private chats, pairing codes are limited to 5 tries per 15 minutes, and a re-delivered update is never processed twice.
* REST: project, phase and task ids are checked against the client, and a batch is limited to 1000 readings.
* Feedback is always stored for the current month.
* Uninstall now also removes the client responses table, every plugin option and transient, the Telegram webhook, the private client files and every scheduled event.
* Telegram: revoking or regenerating a portal link from the bot now asks for confirmation first.
* Telegram: on servers that support it (PHP-FPM, LiteSpeed) the webhook answers Telegram at once and finishes the work afterwards, so slow steps such as file downloads no longer cause retries.
* Integration tests for permissions, portal privacy, the REST API and the Telegram bot.
* Fix: the portal dark-mode button now works on light themes, with an accent colour that stays readable on the dark background.
* Portal pages now load their styles and scripts through the WordPress style and script APIs, and every chart, icon and badge built by the plugin passes through wp_kses() before output.
* Tested with WordPress 7.2.

= 1.5.1 =
* Client file storage moved to a private folder, with a check in Tools (replaced in 1.5.3).
* Version 1.5.0.

= 1.5.0 =
* Clients can send files from a waiting item in the portal: PDF, images, Word, Excel, CSV, text and zip, up to the size you set in Settings.
* Files are stored in a per-client random directory, served only through the plugin after an ownership check, and listed on the task for the team.
* The team is notified once when a client sends a file.
* White-label: set the platform name and logo shown in the portal footer, the before/after page and the client emails, and an accent colour for clients that have none of their own. Contrast is still checked per theme.
* A Today screen: what is due, what is late, who is waiting on a client and for how long, clients that went quiet, and what clients did today, with a command bar that searches clients, tasks and KPIs from Ctrl+K or /.
* The Cairo Arabic font is bundled with the plugin, so Arabic text renders the same on every site without a font CDN.

= 1.4.1 =
* Month names in the monthly wins card, the before/after page, the monthly report and the weekly email subject come from the plugin's own translations, so they stay localised even when the site has no core language pack installed.
* The weekly email subject uses a readable localised date instead of a numeric one.

= 1.4.0 =
* Clients can answer a waiting item from the portal: done, or needs clarification with a comment of up to 500 characters. The answer is logged, the task moves, and the team is notified once.
* Portal engagement: the last open per client and a 30 day view sparkline on the dashboard and the client screen, with a green, amber or red chip.
* One daily summary alert when clients have not opened the portal for longer than the threshold you set, plus the same list in the daily digest.
* A monthly wins card built by rules from stored tasks, phases and KPI readings, with a before and after table.
* A read only before and after page behind its own revocable link, with an option to hide absolute values and show percentages only.
* An automatic weekly client email, off by default per client, sent on the day and hour you choose.

= 1.3.0 =
* The primary result now leads the portal as a full width chart with its value, change and target in one card.
* Every KPI card carries a sparkline of its readings next to the change chip.
* The phase card shows a progress ring and a doughnut of task statuses with the counts.
* Budget adds planned versus spent bars and the remaining balance beside the table.
* Section icons, a larger heading scale and one spacing rhythm across the four themes.
* Nothing is faded to show state: every label meets WCAG AA against the surface it sits on, and the contrast panel now checks four component states in each theme as well.

= 1.2.0 =
* Four portal themes with their own layout and typography: Cards, Midnight, Editorial and Bold blocks.
* Theme picker on the client screen with a live preview of that client's own data, and a default theme for new clients in Settings.
* Per-client brand colour, accent colour and logo, applied to every theme through CSS custom properties.
* WCAG AA contrast check in the admin, with a warning when a colour pair fails.
* The logo is printed on the report, and a square logo becomes the home-screen icon.

= 1.1.1 =
* Demo client seeds Arabic copy, a current task, and tasks in every lane.
* An existing demo client is rebuilt in the current shape on upgrade, keeping its link.
* Percentages keep the sign in front in RTL text.
* Demo titles stored as slugs by an earlier build are repaired on upgrade.
* The portal no longer scrolls sideways on a phone.

= 1.1.0 =
* Complete Arabic translation (842 strings) that loads without a WordPress language pack.
* REST KPI readings accept a bare JSON array as well as a readings object.
* Plugin Check clean: every error fixed.

= 1.0.0 =
* First release: clients, projects, phases, board, KPIs, events, budget, updates, access links, monthly reports, feedback, case studies, Telegram bot, REST API, export and import, privacy tools, Arabic translation.

== Upgrade Notice ==

= 2.0.1 =
All database queries are prepared statements, and the hourly client limits are applied correctly.

= 2.0.0 =
Back up your site before updating. Adds a task workspace field and six templates. Review access links before enabling monthly report email.

= 1.2.0 =
Four portal themes, a theme picker with live preview, and per-client brand colours.

= 1.1.0 =
Arabic translation completed, REST batch parsing fixed, Plugin Check clean.
