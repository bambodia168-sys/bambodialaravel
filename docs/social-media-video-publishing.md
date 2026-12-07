# SMM.5.4 — Video publishing

Reuse the private MP4 snapshots, SHA-256 validation, ffprobe, approval, scheduling and existing worker. Facebook supports one video, no photos; LinkedIn member additionally has a 20 MiB cap and a separate default-off SOCIAL_MEDIA_LINKEDIN_MEMBER_VIDEO_ENABLED flag. Global SOCIAL_MEDIA_VIDEO_PUBLISHING_ENABLED remains default off. No migration or scheduler change. Text and photo publisher is unchanged.

Reference: LearnCambodia PR #191, commit 8582dabee5b2d64084a327d54f53ae6f60221b3d, app/Support/PagePublishing.php and docs/social-video-publishing.md. The observed member signed URL pattern and complete ordered partition checks are reused, without bearer on binary PUT. Initialization was observed live, but the source documentation does not establish live upload, finalization, availability or public post success. Ton Samith's inspected FacebookGraphClient implements text/photos, not video. Do not claim live acceptance based on HTTP fakes.

Before activation verify actual ffprobe, upload size limits and genuine playable MP4. LinkedIn member video requires authorized unpublished asset compatibility verification for the exact configured app and API version, then separately approved live test. Never replay ambiguous requests, expose signed URLs, or expand provider scopes automatically. Existing schedule and owner/approval checks remain in force.
