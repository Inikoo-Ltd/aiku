import assert from "node:assert/strict"
import test from "node:test"
import { nextMondayAtNine } from "../../resources/js/Components/Messaging/scheduleTimes.ts"

test("next Monday at 9:00 is the coming Monday from any weekday", () => {
	assert.equal(nextMondayAtNine("UTC", new Date("2026-12-15T10:00:00Z")), "2026-12-21 09:00")
	assert.equal(nextMondayAtNine("UTC", new Date("2026-12-18T16:00:00Z")), "2026-12-21 09:00")
	assert.equal(nextMondayAtNine("UTC", new Date("2026-12-20T08:00:00Z")), "2026-12-21 09:00")
})

test("on a Monday it is the Monday a week later", () => {
	assert.equal(nextMondayAtNine("UTC", new Date("2026-12-21T07:00:00Z")), "2026-12-28 09:00")
})

test("the week turns over in the sender's own time zone", () => {
	const sundayEveningInLondon = new Date("2026-12-20T23:30:00Z")

	assert.equal(nextMondayAtNine("Europe/London", sundayEveningInLondon), "2026-12-21 09:00")
	assert.equal(nextMondayAtNine("Asia/Makassar", sundayEveningInLondon), "2026-12-28 09:00")
})

test("it crosses month and year ends", () => {
	assert.equal(nextMondayAtNine("UTC", new Date("2026-12-31T12:00:00Z")), "2027-01-04 09:00")
})
