# Social Media Manager — development foundation

SMM.1 is a gated administrator draft workspace. No provider requests, public posting, scheduler registration or live configuration are implemented in this phase.

* Use SOCIAL_MEDIA_MANAGER_ENABLED=true only in an isolated preview after the additive migration.
* OAuth, live publication and automatic scheduling have independent false defaults.
* Existing super administrators retain access. Ordinary administrators require explicit manager and separate publishing grants; staff and customer roles cannot access the workspace.
* Keep publishing credentials separate from login; provider versions must be explicitly configured and verified before enabling OAuth.
* Meta reference: https://developers.facebook.com/docs/graph-api/reference/page/feed/ and https://developers.facebook.com/docs/graph-api/reference/user/accounts/
* LinkedIn reference: https://learn.microsoft.com/en-us/linkedin/marketing/community-management/shares/posts-api and https://learn.microsoft.com/en-us/linkedin/marketing/community-management/shares/videos-api
* Next: provider-specific authorization discovery, immutable media snapshots and preview/confirmation, then durable per-destination scheduling and asynchronous processing. Never retry an ambiguous public publication request.
* Keep the PR stacked on the accepted operational READ branch until the older main branch is reconciled. No source reinstall or live migrations are authorized by this foundation commit.
