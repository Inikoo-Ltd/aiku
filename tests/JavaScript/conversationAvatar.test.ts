import assert from "node:assert/strict"
import test from "node:test"
import { conversationAvatar } from "../../resources/js/Components/Messaging/conversationAvatar.ts"

const me = { id: 1, avatar: "me.jpg" }
const colleague = { id: 2, avatar: "colleague.jpg" }
const another = { id: 3, avatar: "another.jpg" }

test("a direct chat shows the colleague's photo", () => {
	assert.equal(conversationAvatar({ type: "dm", participants: [me, colleague] }, 1), "colleague.jpg")
})

test("a group channel shows no member's photo, so the group icon is drawn instead", () => {
	assert.equal(conversationAvatar({ type: "group", participants: [me, colleague, another] }, 1), null)
})

test("a colleague without a photo or a missing conversation gives no photo", () => {
	assert.equal(conversationAvatar({ type: "dm", participants: [me, { id: 2 }] }, 1), null)
	assert.equal(conversationAvatar(undefined, 1), null)
})
