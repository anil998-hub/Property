# Richa AI: installation

## Install (production)

The module is enabled through configuration import. `core.extension` lists it, and the two user roles get the "use" permission.

```bash
cd /home/realestate.heavengoldinfotech.com/public_html
vendor/bin/drush sql:dump --gzip --result-file=../backup-pre-richa-$(date +%F-%H%M).sql
git pull origin anil
vendor/bin/drush config:status   # expect: core.extension, heaven_gold_richa_ai.settings, user.role.anonymous, user.role.authenticated
vendor/bin/drush config:import -y
vendor/bin/drush cr
```

Richa stays **switched off** after install. Visitors see nothing, and the API answers 403.

## AI provider key (Phase 3)

Never put the key in configuration, the admin form, JavaScript or git. The repository is public.

```php
// sites/default/settings.local.php: on your computer AND on the server.
// Git ignores this file. Never use settings.production.php: it is in the
// public repository.
$settings['richa_ai_openai_api_key'] = 'sk-…';
```

An `OPENAI_API_KEY` environment variable also works. Check under Reports » Status report ("Richa AI") or on the settings page ("API key: Set on the server").

## Knowledge index (RAG)

Installing the module builds the index of passages, which works without a key. After adding the key, add the embeddings once:

```bash
vendor/bin/drush --uri=https://realestate.heavengoldinfotech.com richa:index
vendor/bin/drush --uri=https://realestate.heavengoldinfotech.com richa:ask "Is there a school near Nidhivan?"
```

After that, cron embeds new or changed passages, and saving content re-indexes it straight away. Embeddings for the whole site cost very little: about 166 passages of 120–200 words each. Check your provider's current price.

## Chat (Phase 3) on a site that already has the module

```bash
vendor/bin/drush updatedb -y        # creates richa_conversation and richa_message
vendor/bin/drush config:import -y   # chat settings, model
vendor/bin/drush cr
```

While Richa is switched off, only administrators see the chat button, so log in to test on the live site. Before switching her on:
- update the privacy policy (AI chat processed by OpenAI, stored for `chat.retention_days`);
- make sure cron runs (it deletes old chats and embeds new content).

## Leads (Phase 4)

No database or config change. Deploy with `git pull`, then run `vendor/bin/drush php:script scripts/privacy-richa-leads.php` (privacy policy: the chat form), then `drush cr`.

## Settings

Configuration » Heaven Gold » Richa AI (`/admin/config/heaven-gold/richa-ai`, permission "Administer Richa AI"):
- switched on/off
- provider and model
- welcome message
- languages
- maximum results

## Richa's photo

Save the approved photo as `modules/custom/heaven_gold_richa_ai/images/richa.jpg`. Use no other face.

## Uninstall

`drush pmu heaven_gold_richa_ai` removes the module, its settings and its permissions. It doesn't touch listings or leads.
