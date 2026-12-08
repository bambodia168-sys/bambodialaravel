# Telegram listing promotion — Phase 1
Administrator-only manual publishing from Social Media Manager > Listings. Reuses ListingContent's public eligibility and preview exclusions. No automatic posting, scheduling, changes to Facebook/LinkedIn, or MCP changes.

Configure privately on server: TELEGRAM_LISTINGS_BOT_TOKEN from BotFather, TELEGRAM_LISTINGS_CHAT_ID as the verified numeric supergroup ID, TELEGRAM_LISTINGS_ENABLED=true after migration and preview acceptance. TELEGRAM_LISTINGS_PUBLISHING_ENABLED defaults false; enable separately only after identity and bot posting permissions are confirmed. Do not paste token into chat, CLI arguments, logs or repository. Bot must be able to post to @bambodia. getChat verifies numeric ID, supergroup and username prior to a send. Telegram renders link preview when available; no direct featured-image upload in this phase.

A unique publication ledger blocks duplicate sends and ambiguous retries. 'sending' after interruption or 'unconfirmed' requires manual group inspection; no retry/reset UI in this initial phase. Listing text is a snapshot, with public URL and inline link button. The preview fingerprint must match at confirmation. No actual provider requests in CI.

Production migration, activation and first real post are not authorized by development acceptance alone. Preserve local route/config/layout changes; use an incremental deployment.
