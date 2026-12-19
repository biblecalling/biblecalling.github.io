# Bible Calling CMS - Cloudflare Worker Gateway

This serverless Cloudflare Worker provides a secure, zero-cost (₹0/month) authentication gateway and path-jailed Git proxy for the Bible Calling Jekyll CMS.

---

## 1. Security Architecture & Threat Model

* **No Credentials in Browser**: GitHub OAuth secrets and GitHub access tokens reside exclusively in Worker memory and encrypted cookies. Browser JavaScript never accesses or stores privileged GitHub tokens.
* **No localStorage/sessionStorage Token Storage**: Mitigates client-side XSS token theft.
* **AES-256-GCM Native Web Crypto**: High-entropy 256-bit server key directly imports into `crypto.subtle` for authenticated encryption of the session payload.
* **Double-Submit CSRF + Origin Verification**: All state-changing requests (`POST`, `PUT`, `DELETE`) require Origin matching, `Sec-Fetch-Site` validation, and an `X-CSRF-Token` header.
* **Strict Server-Side Whitelist**: Only GitHub logins specified in `ALLOWED_GITHUB_USERS` are granted access.
* **Path & Operation Jailing**:
  * Writing to `main` or `master` is **strictly blocked** with HTTP 403.
  * All draft saves must target an isolated feature branch matching `cms/*` (e.g., `cms/draft-<slug>`).
  * File paths are strictly validated to `_posts/*.md` or `_drafts/*.md`. Any path traversal (`..`, null bytes, slashes) is rejected with HTTP 400.

---

## 2. GitHub App Setup (Minimum Privilege Scoping)

Instead of a broad personal access token or legacy OAuth App with full repository write access across your account, configure a **GitHub App**:

1. In GitHub, go to **Settings** > **Developer Settings** > **GitHub Apps** > **New GitHub App**.
2. **App Name**: `Bible Calling CMS Gateway`
3. **Homepage URL**: `https://biblecallingdailydevotional.com/`
4. **Callback URL**: `https://<YOUR-CMS-WORKER-DOMAIN>/api/auth/callback`
   *(e.g., `https://biblecalling-cms-worker.<subdomain>.workers.dev/api/auth/callback`)*
5. **Expire user authorization tokens**: Check **ON** (automatically cycles user tokens every 8 hours).
6. **Webhook**: Active: **OFF** (no webhook URL required for Stage 2).
7. **Repository Permissions**:
   * **Contents**: `Read and write` (Allows reading posts and committing to isolated `cms/*` branches).
   * **Pull requests**: `Read and write` (Allows opening review PRs for drafts).
   * **Metadata**: `Read-only` (Mandatory default by GitHub).
   * *All other permissions (Administration, Issues, Actions, Secrets, Workflows): **No access**.*
8. Click **Create GitHub App**.
9. Install the App onto your repository `biblecalling/biblecalling.github.io`.
10. Note your **Client ID** and generate a **Client Secret**.

---

## 3. Session Key Generation & Secret Provisioning

Generate a cryptographically random 256-bit (32 bytes = 64 hex characters) secret:

```bash
# In PowerShell:
$bytes = New-Object byte[] 32; (New-Object Security.Cryptography.RNGCryptoServiceProvider).GetBytes($bytes); ($bytes | ForEach-Object { "{0:x2}" -f $_ }) -join ''

# Or in Linux/macOS:
openssl rand -hex 32
```

Provision secrets to your Cloudflare Worker using Wrangler:

```bash
cd cms-worker
npx wrangler secret put GITHUB_CLIENT_ID
npx wrangler secret put GITHUB_CLIENT_SECRET
npx wrangler secret put SESSION_SECRET
npx wrangler secret put ALLOWED_GITHUB_USERS
```

*Example for `ALLOWED_GITHUB_USERS`: `biblecalling`*

---

## 4. Key Rotation & Session Expiry

* **Session Lifetime**: Set to 8 hours (`SESSION_TTL_SECONDS = 28800`).
* **Session Key Rotation**: Updating `SESSION_SECRET` via `wrangler secret put SESSION_SECRET` immediately invalidates all existing sessions across the edge with zero downtime, requiring users to re-authenticate with GitHub.
* **Token Revocation**: Clicking **Log Out** in the CMS triggers `POST /api/auth/logout`, which immediately zeroes the `__Host-cms_session` cookie (`Max-Age=0`).
