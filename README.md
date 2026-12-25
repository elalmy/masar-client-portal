<a href="https://ahmed-abdelhamed.com/en/masar-client-portal/"><img src=".wordpress-org/banner-1544x500.png" alt="Masar – Client Portal"></a>

# Masar – Client Portal

[![Release](https://img.shields.io/github/v/release/elalmy/masar-client-portal)](https://github.com/elalmy/masar-client-portal/releases/latest)
[![CI](https://github.com/elalmy/masar-client-portal/actions/workflows/ci.yml/badge.svg)](https://github.com/elalmy/masar-client-portal/actions/workflows/ci.yml)
[![WordPress.org](https://img.shields.io/wordpress/plugin/v/masar-client-portal?label=WordPress.org)](https://wordpress.org/plugins/masar-client-portal/)
![WordPress 6.2+](https://img.shields.io/badge/WordPress-6.2%2B-21759b)
![PHP 7.4+](https://img.shields.io/badge/PHP-7.4%2B-777bb4)
[![License: GPL v2 or later](https://img.shields.io/badge/license-GPL--2.0--or--later-blue)](LICENSE)

Gives every client one private link that shows the plan, the work in progress, what is waiting on them, and their KPIs before and after.

**[WordPress.org](https://wordpress.org/plugins/masar-client-portal/)** · **[Product page](https://ahmed-abdelhamed.com/en/masar-client-portal/)** · **[All my products](https://ahmed-abdelhamed.com/en/products/)** · **[About the author](https://ahmed-abdelhamed.com/en/about/)**

## Why this plugin

Clients ask "what are you working on?" because they cannot see it. Masar answers with a private portal where clients follow the work, reply and send files, while the team runs the work from WP Admin or a Telegram bot. It is built for marketers, media buyers and small agencies.

## Features

- **Private portal link** with optional password, expiry and one-click revoke. Clients need no account.
- **Guided setup** for new clients, with ten starter plans and a visual template editor.
- **Now / Next / Later board** with recurring tasks and an internal/public split, plus list, calendar and timeline views.
- **KPIs** with baseline, target, readings, annotations and an end-of-month projection.
- **Locked monthly reports** that stay exactly as you sent them, with month-to-month comparison.
- **Manager-only billing:** service fees, expenses, renewal dates and printable invoices.
- **Client requests:** clients reply or upload files from the portal, stored in a protected folder with random names.
- **Telegram bot** for tasks, readings, updates and files.
- **Team permissions** enforced in the admin, the bot and the REST API.
- **Four themes** with per-client branding and a WCAG AA contrast check.

## Screenshots

| Dashboard | Client task board |
| --- | --- |
| ![Dashboard](.wordpress-org/screenshot-1.png) | ![Client task board](.wordpress-org/screenshot-3.png) |
| **Marketing results** | **Client portal** |
| ![Marketing results](.wordpress-org/screenshot-6.png) | ![Client portal](.wordpress-org/screenshot-7.png) |

## Installation

In WP Admin, open **Plugins → Add New**, search for **Masar – Client Portal**, then install and activate it. It is also on [WordPress.org](https://wordpress.org/plugins/masar-client-portal/).

To install by hand, download `masar-client-portal.zip` from the [latest release](https://github.com/elalmy/masar-client-portal/releases/latest) and upload it under **Plugins → Add New → Upload Plugin**.

Requires WordPress 6.2+ and PHP 7.4+.

## REST API

Create a key under **Masar → API Keys** and send it in the `X-Masar-Key` header.

```http
POST /wp-json/masar/v1/kpis/12/readings
X-Masar-Key: <your key>
Content-Type: application/json

{"readings":[{"date":"2026-12-01","value":1520},{"date":"2026-12-02","value":1610}]}
```

Sending the same date twice updates the reading. The other endpoints are listed in [`readme.txt`](readme.txt).

## Tests

PHPUnit integration tests cover permissions, portal privacy, file storage, the REST API and the Telegram bot. Setup is described in [`tests/README.md`](tests/README.md).

## Privacy and external services

Data stays in your WordPress database. The only external service is the Telegram Bot API, and only if you configure a bot.

## بالعربي

<div dir="rtl">

إضافة ووردبريس مجانية بتدّي كل عميل رابط خاص يشوف فيه خطة الشغل، واللي بيتنفّذ دلوقتي، والمطلوب منه، ونتائج المؤشرات قبل وبعد، مع تقارير شهرية وإدارة كاملة من تيليجرام.

- [حمّل الإضافة من WordPress.org](https://wordpress.org/plugins/masar-client-portal/)
- [الصفحة الرسمية والشرح: مَسار](https://ahmed-abdelhamed.com/masar-client-portal/)
- [كل المنتجات والإضافات اللي بنيتها](https://ahmed-abdelhamed.com/products/)
- [عن أحمد عبد الحميد](https://ahmed-abdelhamed.com/about/)

</div>

## Author

Built by **[Ahmed Abdelhamed](https://ahmed-abdelhamed.com/en/about/)**, a media buyer and WordPress developer. This plugin is one of the [products and free tools](https://ahmed-abdelhamed.com/en/products/) I build from problems I meet in client work.

Found a bug or have an idea? [Open an issue](https://github.com/elalmy/masar-client-portal/issues). For guides and details, see the [Masar – Client Portal page](https://ahmed-abdelhamed.com/en/masar-client-portal/).

## License

[GPL-2.0-or-later](LICENSE). Changes are listed in [CHANGELOG.md](CHANGELOG.md).
