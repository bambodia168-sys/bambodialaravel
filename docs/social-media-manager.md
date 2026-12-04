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

## SMM.2 development notes

Native OAuth is independently gated. Configure SOCIAL_MEDIA_FACEBOOK_APP_ID, SOCIAL_MEDIA_FACEBOOK_APP_SECRET, SOCIAL_MEDIA_FACEBOOK_GRAPH_VERSION (for example v27.0, subject to app eligibility), SOCIAL_MEDIA_LINKEDIN_CLIENT_ID, SOCIAL_MEDIA_LINKEDIN_CLIENT_SECRET, SOCIAL_MEDIA_LINKEDIN_VERSION (YYYYMM, select supported version). Register the canonical APP_URL callbacks /dashboard/social-media/connect/facebook/callback and /dashboard/social-media/connect/linkedin/callback. Page discovery requires Meta pages_show_list, pages_read_engagement, pages_manage_posts and CREATE_CONTENT, or LinkedIn rw_organization_admin and w_organization_social and approved ADMINISTRATOR/CONTENT_ADMINISTRATOR. Provider-side scope and token checks need real app acceptance; manual fallback is not implemented. Ensure reverse proxy access logs do not retain OAuth callback query strings before enabling OAuth. The draft workspace can attach approved existing Media Library assets or uploaded JPEG/PNG/MP4 as private local immutable snapshots, with bounded bytes, image dimensions and SHA-256. MP4 currently checks MIME and container header, not codec/duration; full provider-specific validation is required before publishing. SMM.3 must implement atomic publication claims and provider processing/verification before any public POST is reachable. No public publishing or automatic scheduling is enabled.

## SMM.3 publishing candidate

Confirm exact saved content and destinations, with password confirmation; timestamps are Cambodia input converted to UTC. The existing scheduler claims one due publication per minute. Public requests are never automatically repeated following ambiguity. Video publishing has an additional disabled-by-default SOCIAL_MEDIA_VIDEO_PUBLISHING_ENABLED flag; requires approved /usr/bin/ffprobe and provider acceptance. The implementation uses a conservative H.264/AAC MP4 subset and maximum 100 MB; LinkedIn multipart upload finalization is followed by durable processing polls. Facebook status checks are read-only. Interrupted uploads/publication claims remain unconfirmed rather than being repeated. Live provider checks, video codec sandbox/runtime validation, real multi-destination acceptance and provider API capabilities remain pending. Do not enable live flags during preview.

## SMM.4.3 composer and connection interface

The Overview no longer embeds a second composer. The dedicated composer groups destinations in a searchable sidebar and displays approved Media Library items in the same builder. A new draft must be saved before attaching media; this preserves the existing versioned immutable snapshot workflow. Existing drafts can search and attach directly, or use the full attachment manager. Page connection controls remain disabled until the independent OAuth gate, permission and provider settings are ready. Facebook personal-profile automatic publishing is unsupported; LinkedIn personal-profile publishing requires separate member authorization and is not implemented in this change. No publishing flags or provider calls are enabled by these changes.
