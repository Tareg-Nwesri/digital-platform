# 12 · Communication: messaging, channels and announcements

SRS: FR-COM-01…10 · HLD: 7.5.1, 10.2

Internal communication between signed-in users. It is not the public contact inbox (08). Module root: `app/Domain/Communication`.

## 1. Tables

Migration `2026_11_30_120000_create_communication_tables`.

### conversations
| Column | Type | Null | Notes |
| --- | --- | --- | --- |
| type | varchar(16) | no | `ConversationType`: Direct, Group, Department, Team; index |
| department_id | FK departments | yes | unique; set only for the Department channel; cascade on delete |
| team_id | FK teams | yes | unique; set only for the Team channel; cascade on delete |
| title | varchar(120) | yes | optional group name |
| created_by | FK users | yes | null on delete |
| last_message_at | timestamp | yes | index; list order |
| timestamps | | | |

### conversation_participants
`conversation_id` (cascade), `user_id` (cascade), `last_read_message_id` (bigint null), `joined_at` (null), timestamps; unique(conversation_id, user_id).

- **Direct and group conversations:** these rows decide who may see the conversation.
- **Channels:** the rows only hold read state. A row is created the first time a member reads the channel.

### messages
`conversation_id` (cascade), `user_id` (FK users, null on delete), `body text` (max 5000), timestamps, soft deletes; index(conversation_id, id).

### announcements
| Column | Type | Null | Notes |
| --- | --- | --- | --- |
| audience | varchar(16) | no | `AnnouncementAudience`: Everyone, Department, Team; index |
| department_id | FK departments | yes | Department audience only |
| team_id | FK teams | yes | Team audience only |
| title_en / title_ar | varchar(160) | no / yes | |
| body_en / body_ar | text | no / yes | plain text, max 5000 |
| is_pinned | boolean | no | pinned items lead the feed and drive the banner |
| send_email | boolean | no | chosen at publish time only |
| published_at | timestamp | yes | set on publish; index |
| author_id | FK users | yes | null on delete |
| timestamps, deleted_at | | | |

### announcement_reads
`announcement_id` (cascade), `user_id` (cascade), `read_at`; unique(announcement_id, user_id). Rows are written with `insertOrIgnore`.

## 2. Reach rules: `ContactRules`

`canStart(User $from, User $to): bool` is false for oneself and for inactive or no-login targets. Otherwise it checks `$to ∈ contacts($from)`.

`contacts(User): Builder<User>` covers active users with a login, minus the viewer:
- Super admin: every user.
- Otherwise, the OR of the rules below that apply. When none applies, the query returns nobody (`1 = 0`):

| Viewer holds | Reaches |
| --- | --- |
| membership of departments D | members of D |
| admin of any department, with A its departments | admins of every department; the super admins; captains/coaches of teams with `department_id ∈ A` |
| membership of teams T | members of T |
| captain/coach of teams L | admins of the supervising departments of L |

`MembershipScope` supplies the id lists from `department_members`, `team_members` and `model_has_roles` joined to `roles` (`captain`, `coach`) and `teams.workspace_id`. The super admin ids come from `User::role('super-admin')` in the platform workspace. These are role rules, not Spatie permissions, so the department ceiling matrix does not show them.

## 3. Conversations: `ConversationService`

| Method | Behaviour |
| --- | --- |
| `start(User $from, list<int> $recipientIds, string $body, ?string $title)` | Every recipient must exist and pass `canStart`, otherwise `DomainRuleViolation` under `recipients`. One recipient → `direct()` (reuses an existing Direct conversation of the pair); several → new Group with the sender. Then `send()`. All in one transaction. |
| `send(Conversation, User, string)` | Create the message, set `last_message_at`, then `markRead` for the author. No rule check: any participant may reply (FR-COM-03). |
| `markRead(Conversation, User)` | `syncWithoutDetaching` the user with `last_read_message_id = max(messages.id)`. |
| `canView(Conversation, User)` | Department → `Department::hasMember`; Team → `Team::hasMember`; otherwise a participant row exists. |
| `visibleTo(User)` | Direct/Group with a participant row, OR Department channels of the user's departments, OR Team channels of the user's teams. |
| `ensureChannels(User)` | `firstOrCreate` the channel of each of the user's departments and non-archived teams. Called when the messages page renders. |
| `unreadCounts(User, ids)` / `unreadTotal(User)` | Messages from other people with `id > COALESCE(last_read_message_id, 0)`, grouped by conversation. |
| `titleFor(Conversation, User)` | Department or team name; the group title; else the other participants' names. |

Conversations are **not** authorised through `Gate`: `Gate::before` lets the super admin through everything, and FR-COM-03 forbids that. The controller calls `canView` and answers 404.

## 4. Announcements: `AnnouncementService`, `AnnouncementPolicy`

| Method | Behaviour |
| --- | --- |
| `audiencesFor(User)` | `{everyone: bool, departments: {id, name}[], teams: {id, name}[]}`. The super admin gets all three. A department admin gets their admin departments and the non-archived teams they supervise. A captain gets their teams. |
| `canPost(User)`, `canPostTo(User, audience, ?departmentId, ?teamId)` | Read from `audiencesFor`. |
| `visibleTo(User)` | Published, and: the super admin sees all; others see Everyone, or their own (`author_id`), or Department audiences for their departments and the supervising departments of their teams, or Team audiences for their teams. |
| `unreadFor(User)` | `visibleTo`, minus their own, minus rows in `announcement_reads`. |
| `banner(User)` | The newest unread pinned one. |
| `publish(array, User)` | Checks `canPostTo` (otherwise `DomainRuleViolation` under `audience`), creates it with `published_at = now()`. When `send_email` is set, `recipients()->chunkById(200)` and `Notification::send(…, AnnouncementPublishedNotification)` (ShouldQueue, mail, recipient locale). |
| `update(Announcement, array, User)` | Same check; never mails. |
| `recipients(Announcement)` | Active users with a login and an e-mail in the audience, minus the author. A Department audience includes the members of the teams it supervises. |

`AnnouncementPolicy`: `create` → `canPost`; `update`/`delete` → the author, still allowed for that audience. The super admin passes through `Gate::before`.

## 5. Routes (middleware `auth`, `verified`; no workspace)

| Method | URI | Name | Controller@action | Check |
| --- | --- | --- | --- | --- |
| GET | `/messages` | `messages.index` | `Communication\MessageController@index` | signed in |
| POST | `/messages` | `messages.store` | `@store` (throttle 30/min) | ContactRules |
| GET | `/messages/{conversation}` | `messages.show` | `@show` (marks read) | canView, else 404 |
| POST | `/messages/{conversation}` | `messages.reply` | `@reply` (throttle 60/min) | canView, else 404 |
| GET | `/announcements` | `announcements.index` | `Communication\AnnouncementController@index` (marks the page read) | signed in |
| GET | `/announcements/create` | `announcements.create` | `@create` | create |
| POST | `/announcements` | `announcements.store` | `@store` | create + canPostTo |
| GET | `/announcements/{announcement}/edit` | `announcements.edit` | `@edit` | update |
| PUT | `/announcements/{announcement}` | `announcements.update` | `@update` | update + canPostTo |
| DELETE | `/announcements/{announcement}` | `announcements.destroy` | `@destroy` | delete |
| POST | `/announcements/{announcement}/read` | `announcements.read` | `@read` (banner dismiss) | visible, else 404 |

`Navigation` adds **Messages** (`message-square`) and **Announcements** (`megaphone`) to every sidebar: in the console under `communication`, and in team workspaces under a `messages` group.

## 6. Form Requests

| Request | Rules |
| --- | --- |
| `StartConversationRequest` | `recipients` required array 1–50 of distinct integers; `title` nullable max 120; `body` required max 5000 |
| `ReplyRequest` | `body` required max 5000 |
| `AnnouncementRequest` | authorize `create` or `update`; `audience` in enum; `department_id` required if department; `team_id` required if team; `title_en` required max 160; `title_ar` nullable max 160; `body_en` required max 5000; `body_ar` nullable max 5000; `is_pinned`, `send_email` boolean |

## 7. Pages and props

| Page | Props |
| --- | --- |
| `messages/Index.vue` | `conversations: {id, type, title, preview, lastMessageAt, unread}[]`; `thread: null \| {id, type, title, members: string[], messages: {id, body, author, mine, sentAt}[]}` (last 100); `contacts?` (optional prop, loaded when the New message dialog opens). `usePoll(10000, {only: ['conversations', 'thread', 'inbox']})`. Channels are listed under "Group chats". Enter sends and Shift+Enter adds a new line. |
| `announcements/Index.vue` | `announcements` (paginated by 15: `{id, title, body, audience, author, isPinned, publishedAt, isNew, canEdit}`), `canCreate` |
| `announcements/Form.vue` | `announcement: null \| {...}`, `audiences` from `audiencesFor` |

Shared prop `inbox` (HandleInertiaRequests): `{messages: int, announcements: int, banner: null | {id, title, body}}`. `AppSidebar` turns the counts into `SidebarMenuBadge`s, and `components/communication/AnnouncementBanner.vue` in `AppLayout` shows the banner.

## 8. Notifications
- `AnnouncementPublishedNotification`: queued mail with the subject `communication.mail.subject`, the audience, the body (limited to 1000 characters) and a link to `announcements.index`.

## 9. Tests
- `ContactRulesTest`: the super admin reaches anyone; members stay in their department; admins reach their department, other admins and super admins but not other departments' members; team members reach teammates; captains ↔ supervising admins only; inactive accounts, oneself and users without memberships are refused.
- `MessagingTest`: a direct conversation is reused; group with a title; recipients out of reach are refused; a member can reply to the super admin; non-participants and the super admin get 404; a channel follows membership; unread counts clear on open; the contacts prop lists only reachable people.
- `AnnouncementsTest`: posting rights per audience; visibility per audience; e-mail only when asked, to the right people; banner and read tracking; the feed marks reads; only the author edits and deletes.
