# Project Tracking — vertical menu and conversation windows

The project section rail is shared by the Admin/Staff and participant project layouts; its active section is still addressable by the existing hash links. A phone uses a collapsible vertical menu instead of horizontal scrolling.

The existing order conversation is **General** (null topic). New named topics belong to one verified marketplace order. Both verified participants can create and read topics; the topic creator can rename, archive, and restore them. Archiving is a reversible delete-like action that preserves message history. No admin/staff private chat access is added. Message and attachment permissions, filtering, revision checks, safe rendering, malware screening, and audit behavior remain intact.

The topic directory is loaded on demand. A maximum of 16 saved topics and three visible desktop windows per project keeps polling and layout bounded. Each window has a separate editor, scroll history, cursor, and attachment state. Desktop/tablet windows can be positioned and resized by pointer or keyboard; phones show one touch-friendly window at a time. Close/minimize does not delete messages or discard in-page drafts. The full rich editor is available through Formatting.

Migration is additive: the new topic table and nullable topic ID do not rewrite legacy rows. General remains accessible through the original conversation endpoints, with new topics selected by the optional `topic` parameter. Rolling back the schema after topic conversations are in use would discard their grouping; prefer retaining the additive schema for a code rollback and keep a database backup.
