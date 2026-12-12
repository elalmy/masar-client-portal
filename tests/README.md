# Masar tests

Integration tests that run inside a real WordPress install (the official WordPress test library).
They cover:

- **Permissions**: a team member cannot read or change another client's links, tasks, KPIs, updates, phases or budgets, and can only undo their own actions on their own clients. A locked monthly report can't be undone.
- **Privacy**: internal tasks and internal notes, and files attached to them, never reach the portal. Revoked and expired links are invalid.
- **REST**: keys, scopes, the one-client limit, batch upsert and the 1000-reading cap.
- **Telegram**: the bot only works in private chats, pairing codes allow 5 tries, revoke/regenerate ask for confirmation first, and a webhook update that Telegram sends twice is only processed once. No request is sent to Telegram.

The `tests` folder is listed in `.distignore`, so it is left out of the WordPress.org zip.

## Run them

You need PHP 7.4+, Composer, and a database. MySQL works, and so does SQLite through the official
[SQLite Database Integration](https://wordpress.org/plugins/sqlite-database-integration/) drop-in.

1. In any folder, install the test tools:

   ```
   composer require --dev phpunit/phpunit:^9.6 yoast/phpunit-polyfills:^2.0 wp-phpunit/wp-phpunit roots/wordpress-no-content
   ```

2. Copy `vendor/wp-phpunit/wp-phpunit/wp-tests-config-sample.php` to `wp-tests-config.php`. Set `ABSPATH` to `vendor/roots/wordpress-no-content/` and fill in the database settings. Use an empty database, because the tests wipe it.

3. From the plugin folder, run:

   ```
   WP_PHPUNIT__TESTS_CONFIG=/path/to/wp-tests-config.php \
   WP_TESTS_DIR=/path/to/vendor/wp-phpunit/wp-phpunit \
   WP_TESTS_PHPUNIT_POLYFILLS_PATH=/path/to/vendor/yoast/phpunit-polyfills \
   php /path/to/vendor/bin/phpunit
   ```

Run them before every release.
