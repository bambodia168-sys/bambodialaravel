# Project Tracking V3

V3 extends existing verified marketplace order tracking and its private inquiry conversation. No second project database or communication channel is created. Existing order references, delivery decisions, payment records, permissions and API contracts remain authoritative.

## Workspace and navigation
- Admin and authorized staff: portfolio metrics, grid/list/board/timeline/calendar/report views; dedicated overview, oversight, tasks, resources, notifications, and activity tabs. Existing project oversight CRUD, task and resource CRUD, notification delivery and audit events remain.
- Creator and customer: same portfolio and detail language in the appropriate existing account shell, with role-authorized actions for tasks, delivery, schedule, resources, activity, and secure handover.
- The floating conversation opens from the project page, a portfolio link, or its notification link; it becomes a sheet on phones. Closed chat does not poll. Existing rich text, attachment scanning, private authorized download and older message pagination remain.
- Participants may create, read, edit and withdraw their own messages sent by the V3 tracking composer. Edit includes retaining, removing and uploading attachment files. Revision checks prevent stale edits. Withdrawn entries retain a redacted audit identity and revoke file access. Existing inquiry history (including requirements and delivery records) is not editable through V3 because it has no reliable tracking-composer origin flag. Administrators, staff and API tokens do not gain access to the private participant thread.
- All assets are local, tracking-scoped, and require no new packages. Server-rendered forms remain available if the enhancement script fails. Theme switching uses the existing workspace theme.

## Verification
Feature tests cover verified participant scope, sender ownership, immutable legacy history, stale revisions, replacement attachment cleanup and access revocation. The isolated browser test visits admin/staff/customer/creator portfolio and detail in desktop, tablet and mobile light/dark, exercises real section tabs, project views, mobile drawer and private message CRUD. Never send synthetic messages or upload temporary attachments to a real customer's project.
