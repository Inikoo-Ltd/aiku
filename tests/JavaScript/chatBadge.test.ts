import assert from "node:assert/strict"
import test from "node:test"
import { applyMute, badgeOf, loudUnread } from "../../resources/js/Components/Messaging/chatBadge.ts"

const deskMadeInAiku = () => ({ type: "group", name: "qa-647-five", is_muted: true, unread_count: 3, has_mention: true, badge_count: 0 as number | null })

test("a chat muted when the page was opened counts again once unmuted, without a reload", () => {
	const desk = deskMadeInAiku()
	assert.equal(badgeOf(desk), 0)

	applyMute(desk, false)
	assert.equal(desk.is_muted, false)
	assert.equal(badgeOf(desk), 1)
})

test("HELP-5368 an unmuted V·Desk with two unread mentions counts both again, not one", () => {
	const desk = { ...deskMadeInAiku(), mention_count: 2 }
	assert.equal(badgeOf(desk), 0)

	applyMute(desk, false)
	assert.equal(badgeOf(desk), 2)

	applyMute(desk, true)
	applyMute(desk, false)
	assert.equal(badgeOf(desk), 2)
})

test("an unmuted direct chat counts every unread message again", () => {
	const direct = { type: "dm", is_muted: true, unread_count: 4, has_mention: false, badge_count: 0 as number | null }

	applyMute(direct, false)
	assert.equal(badgeOf(direct), 4)
})

test("muting a chat takes it out of the number", () => {
	const desk = { ...deskMadeInAiku(), is_muted: false, badge_count: 1 }

	applyMute(desk, true)
	assert.equal(badgeOf(desk), 0)
})

test("the compact sidebar shows no unread number for a muted chat", () => {
	assert.equal(loudUnread(1, true), 0)
	assert.equal(loudUnread(1, false), 1)
	assert.equal(loudUnread(undefined, false), 0)
})
