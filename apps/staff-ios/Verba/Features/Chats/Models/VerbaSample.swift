import Foundation

enum VerbaSample {
    static let people: [VerbaPerson] = [
        VerbaPerson(id: 0, name: "Louis Perez", handle: "louis", statusEmoji: "🏡", statusText: "Working from home", isOnline: true, officeCity: "Sheffield", officeCountry: "United Kingdom", utcOffsetHours: 0),
        VerbaPerson(id: 1, name: "Sarah K.", handle: "sarah", statusEmoji: "🏡", statusText: "Working from home", isOnline: true, officeCity: "Sheffield", officeCountry: "United Kingdom", utcOffsetHours: 0, onLeaveUntil: "9 Jan"),
        VerbaPerson(id: 2, name: "Rina B.", handle: "rina", statusEmoji: "📅", statusText: "In a meeting", isOnline: true, officeCity: "Bali", officeCountry: "Indonesia", utcOffsetHours: 8),
        VerbaPerson(id: 3, name: "Marco T.", handle: "marco", statusEmoji: "🌴", statusText: "On holiday", isOnline: false, officeCity: "Bratislava", officeCountry: "Slovakia", utcOffsetHours: 1, onLeaveUntil: "12 Dec"),
        VerbaPerson(id: 4, name: "Joe O.", handle: "joe", isOnline: true, officeCity: "Sheffield", officeCountry: "United Kingdom", utcOffsetHours: 0),
        VerbaPerson(id: 5, name: "Dava", handle: "dava", isOnline: true, officeCity: "Bali", officeCountry: "Indonesia", utcOffsetHours: 8),
        VerbaPerson(id: 6, name: "Raul", handle: "raul", isOnline: false, officeCity: "Málaga", officeCountry: "Spain", utcOffsetHours: 1),
        VerbaPerson(id: 90, name: "Aiku", handle: "aiku", isOnline: true, isApp: true),
        VerbaPerson(id: 91, name: "aiku-notify", handle: "aiku-notify", isOnline: true, isApp: true),
    ]

    static let threadReplies: [Int: [VerbaMessage]] = [
        40: [
            VerbaMessage(id: 401, authorID: 0, day: "Today", time: "08:10", body: "Noted, AR24811 goes on it."),
            VerbaMessage(id: 402, authorID: 1, day: "Today", time: "08:14", body: "I'll tell the customers."),
            VerbaMessage(id: 403, authorID: 3, day: "Today", time: "08:20", body: "Bay C-07 first then."),
        ],
    ]

    static let chats: [VerbaChat] = [
        VerbaChat(id: "ar24811", title: "AR24811", kind: .ops, unread: 2, isStarred: true, memberIDs: [0, 1, 90], memberCount: 3),
        VerbaChat(id: "po55102", title: "PO-55102 · Ancient Wisdom", kind: .ops, memberIDs: [0, 2], memberCount: 2),
        VerbaChat(id: "rt3381", title: "Return RT-3381", kind: .ops, unread: 1, memberIDs: [0, 4], memberCount: 2),
        VerbaChat(id: "sd7731", title: "Stock delivery SD-7731", kind: .ops, memberIDs: [0, 3], memberCount: 2),
        VerbaChat(id: "ps204", title: "Picking session PS-204", kind: .ops, isMuted: true, memberIDs: [0, 5], memberCount: 2),
        VerbaChat(id: alertsID, title: "Stock alerts", kind: .alerts, unread: 1, memberIDs: [0, 90], memberCount: 2),
        VerbaChat(id: "dispatch-team", title: "Dispatch team", kind: .team, memberIDs: [0, 1, 2, 3, 4], memberCount: 14),
        VerbaChat(id: "dm-sarah", title: "Sarah K.", kind: .direct(personID: 1), isStarred: true, memberIDs: [0, 1], memberCount: 2),
        VerbaChat(id: "dm-rina", title: "Rina B.", kind: .direct(personID: 2), hasMention: true, isStarred: true, memberIDs: [0, 2], memberCount: 2),
        VerbaChat(id: "dm-marco", title: "Marco T.", kind: .direct(personID: 3), unread: 3, memberIDs: [0, 3], memberCount: 2),
        VerbaChat(id: "dm-joe", title: "Joe O.", kind: .direct(personID: 4), isMuted: true, memberIDs: [0, 4], memberCount: 2),
        VerbaChat(id: "dm-dava", title: "Dava", kind: .direct(personID: 5), memberIDs: [0, 5], memberCount: 2),
        VerbaChat(id: "group-smr", title: "Sarah, Marco, Rina", kind: .group, unread: 1, memberIDs: [0, 1, 2, 3], memberCount: 3),
        VerbaChat(id: "returns-team", title: "Returns team", kind: .group, memberIDs: [0, 1, 2, 3, 4], memberCount: 5),
        VerbaChat(id: "warehouse", title: "warehouse", kind: .desk(isPrivate: false), hasMention: true, isStarred: true, memberIDs: [0, 2, 3, 4, 6], memberCount: 62, topic: "Pickups, bays and vans", bookmarks: ["Van rota", "Carrier contacts", "Bay map"]),
        VerbaChat(id: "announcements", title: "announcements", kind: .desk(isPrivate: false), memberCount: 140, topic: "Company news"),
        VerbaChat(id: "customer-service", title: "customer-service", kind: .desk(isPrivate: false), unread: 4, memberIDs: [0, 1, 3], memberCount: 38, topic: "Customer questions"),
        VerbaChat(id: "random", title: "random", kind: .desk(isPrivate: false), memberCount: 120),
        VerbaChat(id: "managers", title: "managers", kind: .desk(isPrivate: true), memberCount: 6),
        VerbaChat(id: "returns-desk", title: "returns-team", kind: .desk(isPrivate: true), unread: 1, memberCount: 8, topic: "Returns"),
        VerbaChat(id: "carriers", title: "carriers", kind: .desk(isPrivate: false), memberCount: 14, topic: "Carrier news and contacts", isMember: false),
        VerbaChat(id: "training", title: "training", kind: .desk(isPrivate: false), memberCount: 23, topic: "Courses and how-tos", isMember: false),
        VerbaChat(id: "xmas-2025", title: "xmas-2025", kind: .desk(isPrivate: false), memberCount: 41, topic: "Christmas 2025 rush", isArchived: true),
        VerbaChat(id: "old-warehouse", title: "old-warehouse", kind: .desk(isPrivate: false), memberCount: 30, isArchived: true),
        VerbaChat(id: "temp-staff", title: "temp-staff", kind: .desk(isPrivate: true), memberCount: 9, isArchived: true),
    ]

    static let alertsID = "alerts"

    static let messages: [String: [VerbaMessage]] = [
        "dm-sarah": [
            VerbaMessage(id: 1, authorID: 1, day: "Yesterday", time: "16:02", body: "Can you check why AR24811 is still in picking?"),
            VerbaMessage(id: 2, authorID: 1, day: "Yesterday", time: "16:02", body: "The customer asked twice."),
            VerbaMessage(id: 3, authorID: 0, day: "Yesterday", time: "16:10", body: "On it. Two lines wait for stock from goods in.", reactions: [VerbaReaction(emoji: "✅", count: 1, isMine: false), VerbaReaction(emoji: "👀", count: 2, isMine: true)], delivery: .read, readBy: [VerbaReceipt(personID: 1, time: "16:11")]),
            VerbaMessage(id: 4, authorID: 1, day: "Today", time: "09:14", body: "Did the stock arrive?", quote: VerbaQuote(author: "Louis Perez", text: "On it. Two lines wait for stock from goods in.")),
            VerbaMessage(id: 5, authorID: 0, day: "Today", time: "09:16", body: "Yes, here is the bay.", attachment: .photo(label: "photo: bay C-07-4"), delivery: .read, readBy: [VerbaReceipt(personID: 1, time: "09:17")]),
            VerbaMessage(id: 6, authorID: 1, day: "Today", time: "09:18", body: "Perfecto, gracias. Le digo al cliente.", translation: "Perfect, thanks. I'll tell the customer."),
            VerbaMessage(id: 7, authorID: 1, day: "Today", time: "09:18", body: "", attachment: .voice(seconds: 24), note: "Writing out what was said…"),
            VerbaMessage(id: 8, authorID: 1, day: "Today", time: "09:20", body: "Christmas carrier cut-offs, final list:", attachment: .file(name: "Carrier-cutoffs-2026.pdf", kind: "PDF", size: "482 KB"), isForwarded: true),
            VerbaMessage(id: 9, authorID: 1, day: "Today", time: "09:22", body: "Can you ship it today?"),
        ],
        "ar24811": [
            VerbaMessage(id: 20, authorID: 1, day: "Today", time: "09:14", body: "Customer asks if the bath bombs can ship today with the rest. Are they in stock? @Aiku check please"),
            VerbaMessage(id: 21, authorID: 90, day: "Today", time: "09:14", body: "", note: "Answered privately to Sarah K."),
            VerbaMessage(id: 22, authorID: 0, day: "Today", time: "09:16", body: "Picking them now from C-07-4, all 12 there. Ships on the 15:30 pickup.", delivery: .read, readBy: [VerbaReceipt(personID: 1, time: "09:17"), VerbaReceipt(personID: 2, time: "09:30")], deliveredTo: [VerbaReceipt(personID: 3, time: "09:16")]),
            VerbaMessage(id: 23, authorID: 90, day: "Today", time: "09:17", body: "I can tell the customer.", approval: VerbaApproval(instruction: "Email the customer: \"Your order ships today on the 15:30 pickup.\"")),
            VerbaMessage(id: 24, authorID: 90, day: "Today", time: "09:18", body: "", note: "Aiku is working on it…"),
            VerbaMessage(id: 25, authorID: 0, day: "Today", time: "09:19", body: "Label printed.", delivery: .failed),
        ],
        "warehouse": [
            VerbaMessage(id: 39, authorID: 6, day: "Mon", time: "11:20", body: "Bay map is in the bookmarks. Ask before moving a bay.", isPinned: true),
            VerbaMessage(id: 40, authorID: 2, day: "Today", time: "08:02", body: "Van 2 leaves at 15:30 today, not 16:00.", reactions: [VerbaReaction(emoji: "👍", count: 4, isMine: false), VerbaReaction(emoji: "🚚", count: 2, isMine: false)], replyCount: 3, isPinned: true),
            VerbaMessage(id: 41, authorID: 91, day: "Today", time: "08:30", body: "12 orders waiting for stock at Europa Drive."),
            VerbaMessage(id: 42, authorID: 3, day: "Today", time: "09:05", body: "Bay C-07 restocked.", isEdited: true, earlierVersions: ["Bay C-07 restocked this morning."]),
            VerbaMessage(id: 43, authorID: 4, day: "Today", time: "09:10", body: "", isDeleted: true),
            VerbaMessage(id: 44, authorID: 0, day: "Today", time: "09:12", body: "Van 3 is booked for tomorrow at 10:00.", delivery: .delivered, readBy: [VerbaReceipt(personID: 2, time: "09:13")], deliveredTo: [VerbaReceipt(personID: 3, time: "09:12"), VerbaReceipt(personID: 4, time: "09:12")]),
        ],
        alertsID: [
            VerbaMessage(id: 60, authorID: 90, day: "Today", time: "06:52", body: "", alert: VerbaAlertCard(state: .resolved(by: "Louis"), lastSeen: "Last seen 14 h ago", text: "✔️ Test alert from Iteru, please ignore")),
            VerbaMessage(id: 61, authorID: 90, day: "Today", time: "08:40", body: "", alert: VerbaAlertCard(state: .backOn(times: 3), lastSeen: "Last seen 22 min ago", text: "🌐 awgifts.sk returns 502 on checkout")),
            VerbaMessage(id: 62, authorID: 90, day: "Today", time: "09:48", body: "", alert: VerbaAlertCard(state: .needsSomeone, lastSeen: "Last seen just now", text: "📦 Cloudflare refused 43 storefront cache purges")),
        ],
    ]

    static let activity: [VerbaActivityItem] = [
        VerbaActivityItem(id: 1, personID: 1, kind: .direct, place: nil, time: "now", text: "Customer asks if the bath bombs can ship today with the rest.", isUnread: true, chatID: "dm-sarah"),
        VerbaActivityItem(id: 2, personID: 2, kind: .mention, place: "#warehouse", time: "12 min", text: "@Louis can you check bay C-07 before the 15:30 pickup?", isUnread: true, chatID: "warehouse"),
        VerbaActivityItem(id: 3, personID: 3, kind: .thread(replies: 3), place: "#customer-service", time: "09:41", text: "Done, the label is reprinted.", isUnread: false, chatID: "customer-service"),
        VerbaActivityItem(id: 4, personID: 90, kind: .callSummary, place: "Dispatch stand-up", time: "Yesterday 16:10", text: "Three late orders moved to tomorrow; Rina checks the courier contract.", isUnread: false, chatID: "dispatch-team"),
    ]

    static let calls: [VerbaCallEntry] = [
        VerbaCallEntry(id: 1, title: "Dispatch stand-up", initials: "DS", colourSeed: 2, isVideo: true, outcome: .live, time: "Today 10:30", people: "Rina B., Marco T., Joe O."),
        VerbaCallEntry(id: 2, title: "inikoo", initials: "IN", colourSeed: 7, isVideo: false, outcome: .noAnswer, time: "Today 11:37"),
        VerbaCallEntry(id: 3, title: "Marco T.", initials: "MT", colourSeed: 1, isVideo: false, outcome: .missed, time: "Today 10:02"),
        VerbaCallEntry(id: 4, title: "Testing meeting", initials: "TM", colourSeed: 5, isVideo: true, outcome: .answered(minutes: 95), time: "Thursday, 3 December 15:25", people: "Artha, Andi, Dava Moreno, Steven Wicca Alfredo, Sefti, Aditya Rizky", summary: "Appointments setup works for two shops. Andi moves the Google Calendar guide to the help centre; Dava tests the reminder emails before Friday.", transcript: [
            VerbaTranscriptLine(speaker: "Artha", time: "15:26", text: "Both shops can take appointments now."),
            VerbaTranscriptLine(speaker: "Andi", time: "15:31", text: "I'll move the Google Calendar guide to the help centre."),
            VerbaTranscriptLine(speaker: "Dava Moreno", time: "15:44", text: "I'll test the reminder emails before Friday."),
        ]),
        VerbaCallEntry(id: 5, title: "Sarah K.", initials: "SK", colourSeed: 0, isVideo: false, outcome: .answered(minutes: 12), time: "Thursday, 3 December 09:20", isSummaryPending: true),
    ]

    static let stories: [VerbaStory] = [
        VerbaStory(id: 1, category: "Operations", day: "Tuesday 2 December", headline: "Christmas cut-off dates for every carrier", blurb: "Last pickups and what to tell customers who order late.", author: "Raul", place: "V-Desk #warehouse", hasPicture: true),
    ]

    static let updates: [VerbaUpdate] = [
        VerbaUpdate(id: 1, initials: "SK", colourSeed: 0, lead: "New returns label", rest: "now prints from the packing bench.", day: "Today"),
        VerbaUpdate(id: 2, initials: "MT", colourSeed: 1, lead: "Málaga office", rest: "moves to the new building on Monday.", day: "Yesterday"),
    ]

    static let statusPresets: [VerbaStatusPreset] = [
        VerbaStatusPreset(emoji: "📅", text: "In a meeting", clearsAfter: "1 hour"),
        VerbaStatusPreset(emoji: "🚗", text: "Commuting", clearsAfter: "30 minutes"),
        VerbaStatusPreset(emoji: "🍽️", text: "At lunch", clearsAfter: "1 hour"),
        VerbaStatusPreset(emoji: "🏡", text: "Working from home", clearsAfter: "Today"),
        VerbaStatusPreset(emoji: "🤒", text: "Off sick", clearsAfter: "Today"),
        VerbaStatusPreset(emoji: "🌴", text: "On holiday", clearsAfter: "Don't clear"),
    ]

    static let quickReactions = ["✅", "👀", "🙌"]
    static let quickReplies = ["Yes", "No", "I'll check"]
}
