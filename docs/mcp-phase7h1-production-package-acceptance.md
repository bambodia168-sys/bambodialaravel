# Phase 7H.1 production release preparation acceptance

Administrator terminal evidence for operator 87bb285a4d46aae73a75085e643abd2bc008019c (blob 766a4d63ae24c9a936226d113474197386b11116):
- OPERATOR_FINGERPRINT=PASS
- SEALED_BASELINE_AND_TWO_REPLACEMENT_BLOBS=PASS
- NEW_PATHS_ABSENT=14/14_PASS
- SEALED_CONFIG_ROUTES_ENV_AND_AUTH_SOURCES=PASS
- DOTENV_DISABLED_OR_ABSENT=7/7_PASS; WEB_PROCESS_ENV_NOT_VERIFIED
- PINNED_RELEASE_FILES=16/16_PASS
- APPLICATION_FILES=13; MIGRATION_FILES=3; ALL_STAGED_ONLY
- PHP_SYNTAX=PASS
- ORIGINAL_REPLACEMENT_BACKUPS=2/2_PASS
- PACKAGE=/var/tmp/bambodia-phase7h1-package-tgmq3eg7
- MANIFEST_SHA256=637c03d5cefee72e90a00e75ccfd0eea1db52a1700866b5bc02f65bbe403d8f2
- RELEASE_PACKAGE_PREPARED=PASS
- NO_LIVE_FILES_CHANGED; NO_DATABASE; NO_MIGRATION; NO_ACTIVATION; NO_DEPLOYMENT

This is supplied server evidence, not direct access to the package. Rechecked GitHub: release preparation CI 48966535900 and isolated integration CI 48942961946 successful; exact branches identical at verification. Application candidate 6ab1d308888f7a58aa65ac1bb7c72cc4d4e94e72 remains unchanged. Retain 1,868 accepted assertion executions and 23 separate actual Passport authorization scenarios, all historical MCP evidence and 57 legacy definitions. Phase 7H.1 accepted.

## Phase 7H.2 controlled deployment decision

The three pinned migration files create only new tables:
- 2026_12_11_230000_create_mcp_social_draft_operations.php (de3fbed6420667c62d9cfc942adb79430ae942b1)
- 2026_12_11_231000_create_mcp_social_schedule_approvals.php (19bdb234d209319233c3944800093bc42a873a1b)
- 2026_12_12_020000_create_mcp_social_schedule_operations.php (2a2c8106b6a38a0b4fa7f797cb34c123bb893cd4)

Each has a foreign key to users and creates its own indexes/constraints; no alteration of existing native Social Media Manager tables or existing row data in up(). MySQL DDL is not an all-or-nothing transaction across the three migrations; require preflight table/migration state, privileges, recovery and precise per-migration verification. Never run unrestricted migrate or migrate:rollback. Preserve existing schema, credentials, files, jobs, posts and scheduler. Prior conditional deployment authorization does not explicitly lift the production migration prohibition. Recommend one complete controlled deployment with flags disabled and exact migration authorization rather than partial code-only installation followed by another release. Before writing production, reverify package and current fingerprints, effective web/PHP-FPM feature gate overrides, route/config cache and autoload compatibility, database schema/privileges and recovery readiness. Install only pinned manifest files; preserve locally customized authorization/runtime sources. Recheck 57 legacy definitions, disabled social registry/direct dispatch and native health after installation. No activation or real publishing. Production reverse-proxy logging protection still requires verification before activation, and complete consent/authorization-code issuance flow has not independently been exercised. Keep live registry at 57 until separately authorized activation. No new application tests rerun, no production deployment, migration, activation or merge in this acceptance record.
