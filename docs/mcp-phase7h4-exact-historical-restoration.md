# Phase 7H.4.3B — shared-source review acceptance and exact historical restoration

Administrator supplied redacted review output: pinned review 2/2 and syntax PASS, all four shared source pins PASS, static tokenization PASS, all four diffs untruncated, 23 bounded dependency paths; live Passport requirement present, lock v13.12.0, repository requirement absent. No raw source upload, environment values, DB, production writes or merge. This is static evidence, not fresh runtime acceptance.

Provider: Passport token entity, scope definitions, expiry configuration, active-superadmin authorization view. Bootstrap: MCP auth alias, consent and resource middleware plus separate redirect exception behavior. Console: live lacks three repository invoice worker/recovery commands; preserve repository-only commands and existing native social scheduler. Web: OAuth developer and public endpoints plus unrelated media/job/license/email changes, repository-only invoice and preview-visibility routes. Do not replace shared files wholesale. Redaction prevents exact reconstruction of hidden values; production-only behavior remains to be reviewed.

Recover 23 exact existing public historical blobs: original 12 plus 3 controllers, 6 OAuth migrations, 2 developer views. 21 missing files added and 2 changed files restored (SetLocale exclusion for OAuth/MCP URLs; config/auth Passport guard additive). No migration executed. Preserve all prior 16 Social MCP release pins and all receipts/1868 assertion executions. Isolated reconciliation branch only, not deployable until remaining dependencies/CI validated. No public upload of raw live source. Existing test seams may deliberately reject actual classes; adapt only targeted tests after real runtime assembly, preserve earlier assertions. The original 16 discrepancies and expanded inventory identify 31 distinct differences, 23 exact recoverable and 8 unresolved within this bounded review (not exhaustive whole-site count).

## Exact recovery manifest
| Path | Live and historical blob | Pinned historical commit |
|---|---|---|
| app/Http/Middleware/AuthenticateMcpToken.php | a1121c7c33e04a854dee24f12673d773b6caaaba | bd8542f633186cdf523966ac11560abdf6c5a36a |
| app/Http/Middleware/EnsureMcpOAuthConsentAdmin.php | 641e625f4a12765a3e8da54916235ccb7b337835 | bd8542f633186cdf523966ac11560abdf6c5a36a |
| app/Http/Middleware/RequireMcpOAuthResource.php | ae8922d4a1a82a5dabf11df4877d5aab8fb8093d | bd8542f633186cdf523966ac11560abdf6c5a36a |
| app/Http/Middleware/SetLocale.php | c3a3b1d13a758e32312714cf8b7205604f06d3f9 | bd8542f633186cdf523966ac11560abdf6c5a36a |
| app/Support/Mcp/AdministrationTools.php | 00fdd8e8410b04121ea4d712f3c5637f3f9c63cf | e501cf3cc1c479d14ab1120a81e67d4335b354f9 |
| app/Support/Mcp/BambodiaPassportAccessToken.php | efe76294baf83b71cd477943bec261d617703306 | e501cf3cc1c479d14ab1120a81e67d4335b354f9 |
| app/Support/Mcp/BambodiaTools.php | 0fd9df1e07d735b86c47e3434ea57e622e6d8d48 | e501cf3cc1c479d14ab1120a81e67d4335b354f9 |
| app/Support/Mcp/DraftMediaTools.php | 307b773a568ff3bdf3cb73630728a943d9180573 | e501cf3cc1c479d14ab1120a81e67d4335b354f9 |
| app/Support/Mcp/McpAccessGrant.php | f2aad9c181ad83557a07931f1a2c720a7f7c588a | e501cf3cc1c479d14ab1120a81e67d4335b354f9 |
| app/Support/Mcp/McpResource.php | cc44dc7a22f2eb0e780f4c568bc01578c7dbf479 | e501cf3cc1c479d14ab1120a81e67d4335b354f9 |
| config/auth.php | d0c87999e4401f618631874edfaabb1989b32696 | e501cf3cc1c479d14ab1120a81e67d4335b354f9 |
| config/mcp.php | 215d9b15714e0a6b687191bdab44af54ace10450 | bd8542f633186cdf523966ac11560abdf6c5a36a |
| app/Http/Controllers/Api/BambodiaOAuthRegisterController.php | 290f3d66998315235c9c6350e3b878d458344331 | bd8542f633186cdf523966ac11560abdf6c5a36a |
| app/Http/Controllers/Developer/McpConnectionCenterController.php | 5b6bd7a594bcf91a86bfe1aac86894f5c7516634 | bd8542f633186cdf523966ac11560abdf6c5a36a |
| app/Http/Controllers/Developer/OAuthConnectionController.php | 77c4ff4393ad4a6e0efbfc0e90a32515aa545465 | bd8542f633186cdf523966ac11560abdf6c5a36a |
| database/migrations/2026_11_11_00001_create_oauth_auth_codes_table.php | c700b50e84bc153885a6381dce7984f54b6e4aa2 | bd8542f633186cdf523966ac11560abdf6c5a36a |
| database/migrations/2026_11_11_00002_create_oauth_access_tokens_table.php | 3e50f7f76d546c47abb780385eee36caa90dfe69 | bd8542f633186cdf523966ac11560abdf6c5a36a |
| database/migrations/2026_11_11_00003_create_oauth_refresh_tokens_table.php | afb3c55c9bd7d9bacf5fa35400cb67db5aa28a4f | bd8542f633186cdf523966ac11560abdf6c5a36a |
| database/migrations/2026_11_11_00004_create_oauth_clients_table.php | 9794dc860f7c99fb96772ac3d5a2573fe580d74e | bd8542f633186cdf523966ac11560abdf6c5a36a |
| database/migrations/2026_11_11_00005_create_oauth_device_codes_table.php | ea078319ce0e1a7c098fd0e3768b58354be0801a | bd8542f633186cdf523966ac11560abdf6c5a36a |
| database/migrations/2026_11_11_999999_add_bambodia_mcp_scopes_to_oauth_clients.php | 5db953b9feb651c0bc573dc0829c68bcc3ee7bc9 | bd8542f633186cdf523966ac11560abdf6c5a36a |
| resources/views/developer/mcp-connection.blade.php | b9f4f22c7bc19c2363ab55735c536ffa3c3b8f98 | bd8542f633186cdf523966ac11560abdf6c5a36a |
| resources/views/developer/oauth-connections.blade.php | a133fcc2ef8d02ea5f0e99a25424fefb4c85df98 | bd8542f633186cdf523966ac11560abdf6c5a36a |

## Eight unresolved files
- app/Providers/AppServiceProvider.php 40120b21988c7d554a4d65231cd26a62707e3046
- bootstrap/app.php 07e661cb5b51c2522c59fe3fbcfe8054ccbfc0de
- routes/console.php 2a4a7abb9c50fb0c9110d68a30f208e9a2c47cd7
- routes/web.php fb8cb1ec8dc79d19fd76206915a69f727f7e0f88
- app/Models/User.php d55b2eb8f64abfa242fe612ed772e723201682ca
- composer.json 3196a90bc09cb9fcb6789805dcdacbdacf1fe784
- composer.lock 0737013512004982086e1a1bb6c42514c347430c
- resources/views/auth/oauth/authorize.blade.php 6fbb1cd7ee2f04a2a5889a69c1bb97f701ef3c05

Next: private reviewed source/diff acquisition, Composer dependency compatibility and additive integration preserving repository-only features. Exact source equality is not the goal for shared files where repository-only functionality must remain. No deployment, merge, production writes, approval, scheduling, publication, flag or grant changes. Merge readiness HOLD. Connected registry rechecked 67/10; named grant mcp:use and mcp.write, default permission unchanged.
