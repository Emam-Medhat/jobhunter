# Sign in with Google, LinkedIn and GitHub

The site can sign people in with a third-party account. Each provider is optional and stays off until
its client id and secret are in the environment, so an unconfigured host shows the password form alone.

Three things are fixed in code and have to match the provider's console exactly:

| Provider | Button label | Redirect URI |
| --- | --- | --- |
| Google | Google | `https://globaljobhunter.wuaze.com/auth/google/callback` |
| LinkedIn | LinkedIn | `https://globaljobhunter.wuaze.com/auth/linkedin/callback` |
| GitHub | GitHub | `https://globaljobhunter.wuaze.com/auth/github/callback` |

The URI is `APP_URL` plus `/auth/<provider>/callback`. If `APP_URL` ever changes, these three strings
change with it, and the console entries have to change too.

## What the app does with an answer

1. A provider identity that has signed in before signs in to the account it is already attached to.
2. Otherwise, an address the provider vouches for is matched to an existing account and attached to
   it. That is how a password account and a Google account end up as one account.
3. Otherwise a new candidate account is created: the address counts as verified, the candidate role
   is assigned, a profile is created, and the person lands on the dashboard.
4. An address the provider will not vouch for is never matched to an existing account. The sign-in
   stops with a plain message instead.
5. A suspended account, or one with two-factor or an email code switched on, gets the same refusal or
   the same second step it gets from the password form. The provider's answer never skips it.

Tokens are not stored: the profile is read once, at the callback, and only the id, name, address and
avatar are kept.

## Google

1. Open <https://console.cloud.google.com/> and create a project (or pick one). Name it after the site.
2. Left menu: **APIs & Services → OAuth consent screen** (the console may call it **Google Auth
   Platform → Audience**).
   - User type: **External**.
   - App name: `Global Job Hunter`. Support email: Emam's. Developer contact: Emam's email.
   - **Data access / Scopes**: add `openid`, `.../auth/userinfo.email`, `.../auth/userinfo.profile`.
     All three are non-sensitive, which is why none of this needs a review.
3. **Credentials → Create credentials → OAuth client ID**.
   - Application type: **Web application**.
   - Name: `Global Job Hunter web`.
   - **Authorized redirect URIs**: `https://globaljobhunter.wuaze.com/auth/google/callback`
   - Authorized JavaScript origins: `https://globaljobhunter.wuaze.com` (not needed for this flow,
     harmless to add).
4. Copy **Client ID** and **Client secret**. The secret is shown once.

What blocks sign-in, and what does not:

- The project starts in **Testing**. With only the three scopes above, Google's own documentation says
  any Google user can sign in without being added as a test user, and their sign-in does not expire
  after seven days. They do see a notice that the app is in testing. Press **Publish app** to move to
  **In production**; with no sensitive scopes that does not trigger a review.
- The app name and logo only appear without an "unverified app" notice after brand verification. Sign-in
  itself works without it.
- No company page, no payment and no review queue are involved.

## LinkedIn

1. A LinkedIn **Page** (company page) has to exist first, and the person creating the app has to be an
   admin of it. If there is no Page, create one at <https://www.linkedin.com/company/setup/new>. Do not
   use a placeholder page: a fake page is a stated rejection reason and puts the app at risk.
2. Open <https://www.linkedin.com/developers/apps> → **Create app**. The form requires:
   - App name: `Global Job Hunter`
   - LinkedIn Page: the page from step 1
   - **Privacy policy URL**: a public page on the site (see the blocker below)
   - App logo: a square image, 100×100 or larger
   - The API Terms of Use checkbox
3. **Settings → Verify** → **Generate URL** → send it to the Page super admin (usually the same person)
   → they approve. The link is valid for 30 days. Verification is required before products can be added.
4. **Products** tab → **Sign in with LinkedIn using OpenID Connect** → request it. This is an open
   permission: self-serve, no approval, no review.
5. **Auth** tab → **Authorized redirect URLs** → `https://globaljobhunter.wuaze.com/auth/linkedin/callback`
   (HTTPS, absolute, no query string, no fragment).
6. Copy **Client ID** and **Primary Client Secret**.

What blocks sign-in here, plainly:

- **No Page, no app.** This is the one provider where Emam may have to create something before the
  console work can start at all.
- **A privacy policy URL is a required field on the app form.** The site has no public privacy page
  today, so this needs a decision: either a short `/privacy` page on the site (text to be approved
  before it ships) or an existing public URL that already says what is collected.
- Page verification is a human step with a 30-day link. If it is denied, every link any developer
  generated for that app has to be regenerated.

## GitHub

1. Open <https://github.com/settings/developers> → **OAuth Apps** → **New OAuth App** (under an
   organization instead, if preferred).
2. Fill in:
   - Application name: `Global Job Hunter`
   - Homepage URL: `https://globaljobhunter.wuaze.com`
   - Application description: optional
   - **Authorization callback URL**: `https://globaljobhunter.wuaze.com/auth/github/callback`
3. **Register application**, then **Generate a new client secret** (shown once).
4. Copy **Client ID** and the client secret.

What blocks sign-in here: nothing. No review, no page, no privacy policy requirement. The app asks for
one scope, `user:email`, which is what lets it read the primary address, and only when that address is
verified. An account with no verified primary address is refused with a plain message rather than
guessed at.

GitHub is changing new OAuth apps so that user access tokens always expire (from 5 January 2027). That
does not matter here: the app never stores a token.

## Putting the values on the host

The host has no command line, so this is done with the file manager and phpMyAdmin.

1. **Database.** One additive table, nothing else is touched. Run this in phpMyAdmin on the site's
   database (see `deploy/oauth1-oauth_accounts.sql`, same statement):

   ```sql
   CREATE TABLE `oauth_accounts` (
     `id` bigint unsigned NOT NULL AUTO_INCREMENT,
     `user_id` bigint unsigned NOT NULL,
     `provider` varchar(32) NOT NULL,
     `provider_user_id` varchar(191) NOT NULL,
     `email` varchar(190) DEFAULT NULL,
     `name` varchar(255) DEFAULT NULL,
     `avatar_url` varchar(500) DEFAULT NULL,
     `linked_at` timestamp NULL DEFAULT NULL,
     `last_login_at` timestamp NULL DEFAULT NULL,
     `created_at` timestamp NULL DEFAULT NULL,
     `updated_at` timestamp NULL DEFAULT NULL,
     PRIMARY KEY (`id`),
     UNIQUE KEY `oauth_accounts_provider_provider_user_id_unique` (`provider`,`provider_user_id`),
     UNIQUE KEY `oauth_accounts_user_id_provider_unique` (`user_id`,`provider`),
     KEY `oauth_accounts_email_index` (`email`),
     CONSTRAINT `oauth_accounts_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
   ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
   ```

   Also insert the matching row into `migrations` so the table is not created twice later:

   ```sql
   INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_08_090000_phaseOAUTH1_oauth_accounts', (SELECT MAX(`batch`) FROM (SELECT `batch` FROM `migrations`) AS m));
   ```

2. **Files.** Upload the two archives in `deploy/` (see the deploy message) and extract them over the
   project root: one holds the application files, the other holds the new `vendor` packages that
   sign-in needs (`laravel/socialite` and its four dependencies) plus the regenerated Composer
   autoload maps. Without that second archive the pages that use sign-in will fail to load a class.

3. **Environment.** Add to `.env` on the host, with the values from the three consoles:

   ```
   GOOGLE_CLIENT_ID=
   GOOGLE_CLIENT_SECRET=
   LINKEDIN_CLIENT_ID=
   LINKEDIN_CLIENT_SECRET=
   GITHUB_CLIENT_ID=
   GITHUB_CLIENT_SECRET=
   ```

   Leave `*_REDIRECT_URI` unset: the code derives the exact registered URI from `APP_URL`. A pair left
   empty simply means that button does not appear.

4. **Clear the caches in `bootstrap/cache/`.** Delete every `.php` file there (`config.php`,
   `packages.php`, `services.php`, `routes-*.php`). All of them are rebuilt on the next request. Two
   things break while they exist: new `.env` values are ignored (so no button appears), and the package
   list is the old one, so the sign-in package is never registered and the pages that use it fail.

5. **Clear compiled views.** `storage/framework/views/*.php` must be emptied, because the sign-in and
   registration pages changed.

## Checking it live

Signed out, on the live host:

- `/login` and `/register` show three buttons under the password form, in both languages.
- Each button goes to the provider's own consent page, and the address bar shows the provider's domain,
  not the site's.
- Coming back from the provider lands on `/dashboard` signed in, and the person appears once in
  `oauth_accounts`.
- The password form still signs in as before.

A provider with no credentials shows no button and its route answers by sending the browser back to
`/login` with one sentence, never an error page.
