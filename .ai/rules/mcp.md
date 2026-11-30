---
paths:
  - 'app/Mcp/**'
---

# Mcp

## MCP and staff chat: own conversations only
Decided by Raul on 26 Nov 2026 (INI-427). Through MCP, a user may read only the staff chat conversations they are a member of: their own DMs, the group chats they belong to and the private channels they are in. No other user's conversations, whatever their role, and that includes engineers and admins. This goes through an app-level tool that filters on the authenticated user's membership. Raw SQL stays closed: `staff_messages`, `staff_message_*` and `slack_*` remain under `never` in config/mcp_sql_tiers.php. Every existing or new MCP tool that returns message bodies (for example StaffTasksTool) must apply the same membership check.

## Verba tools on MCP: the user's own Verba, nothing logged, one confirm token per send (INI-596)
Raul, 28 Nov 2026 (INI-596; extends "MCP and staff chat: own conversations only"). verba-tool reads Verba conversations by hasParticipant only (no supervisor or department path, cut at left_at) and Slack channels only through SlackChannel::readableBy, which adds the public V·Desks the person may read in Verba; unknown, foreign and malformed ids get the same answer (WithVerbaConversation::NOT_FOUND), and nothing is marked read. verba-send-tool sends only through SendStaffMessage and SendSlackMessage, strips U+E000 so no real mention is injected, needs the confirm_token of a preview of that exact message (used once, also Slack's idempotency key) and is limited to 20 sends a minute. No tool writes message text or private channel names anywhere others read: never through recordChange (mcp_changes), never in error strings (use slack-<id>), and LogMcpRequest keeps only VERBA_LOGGED_ARGUMENTS for any tool name containing verba. verba-channel-settings-tool is for verba-admin only, public kept channels only, saves through UpdateVerbaChannelSettings with Context audit_user set so the audit names the admin.

## verba-tool search and links (INI-457)
29 Nov 2026 (INI-457). verba-tool search is SearchSlackMessages on visibleTo only: a private V·Desk, Slack DM or Verba conversation is refused, never searched, and the search words are not logged. Files are the links the screen gives, never bytes; voice messages have no link, only their transcript; Verba pictures only has_image.

## The routine address: look-ups run, every other call waits for its person's yes in Verba (INI-460)
Raul, 30 Nov 2026. /mcp/verba-routine (VerbaRoutineServer) is for a person's unattended Claude routine, a trial for the one person set in services.verba_assistant.routine until Anthropic confirms staff routine keys may be kept. Only IsReadOnly tools and verba-questions-tool run, so never mark a tool IsReadOnly if anything it calls writes. Any other call is kept by RequestVerbaApproval and run once by DecideVerbaApproval, exactly as its person saw it, as them and never with borrowed permissions. Details are shown as plain text on the card, never in a message body (messages are translated and formatted). A tool whose call names its target or content only by an id of something kept in aiku goes into VerbaRoutineServer::LEFT_OUT, as the card could not show what is approved. A tool goes into CallToolWithApproval::PREVIEWING only if it changes nothing without confirm and needs its preview's token. verba-manage-tool must check access itself before Verba's own actions, as most of them check it only for web requests. The routine must have only this connector: the normal aiku connector skips the approval.
