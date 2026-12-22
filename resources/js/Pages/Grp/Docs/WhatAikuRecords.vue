<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 05 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import { PageHeadingTypes } from "@/types/PageHeading"
import { faBug, faComments, faShieldCheck, faHistory, faMousePointer, faRoute, faSignIn, faUsers } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"

library.add(faBug, faComments, faShieldCheck, faHistory, faMousePointer, faRoute, faSignIn, faUsers)

defineProps<{
    title: string
    pageHead: PageHeadingTypes
}>()

const sections = [
    {
        icon: "fal fa-mouse-pointer",
        title: ctrans("How you use the screens"),
        what: [
            ctrans("How long you are active on each screen, and how many times you click named buttons, tabs and menu items. It is saved as one total per person, per screen, per day."),
            ctrans("A second total is saved per person, per hour: active time, screens opened and clicks in that hour, without the names of the screens. It shows at which hours of the day each person uses Aiku."),
            ctrans("Only the name of the screen and of the button is saved. No text from the screen, no customer details and nothing you type."),
            ctrans("Active time is time with clicks, typing or scrolling in Aiku in the browser. It is not your hours worked: reading, calls, the mobile apps and work away from the computer do not count."),
        ],
        why: ctrans("To see which parts of Aiku are used the most, so we improve those first and take care when we change them."),
        who: ctrans("Staff who work across the whole group and can open the DevOps dashboard."),
        kept: ctrans("Nothing is deleted automatically yet. The plan is to keep two years."),
    },
    {
        icon: "fal fa-route",
        title: ctrans("The pages you open"),
        what: [
            ctrans("Each page you open in Aiku: the date and time, which page, your device type, browser and operating system, your IP address and the approximate place it points to (country, region, city)."),
        ],
        why: ctrans("For security and for finding the cause of a problem."),
        who: ctrans("System administrators."),
        kept: ctrans("Not deleted automatically."),
    },
    {
        icon: "fal fa-sign-in",
        title: ctrans("Signing in"),
        what: [
            ctrans("Each sign-in: the date and time, IP address, approximate place, device, browser and operating system. Failed attempts are counted, with the time and IP address of the last one."),
            ctrans("When Aiku asks you to add a passkey: that it asked, whether you chose Later, how many times and when. Whether you have a passkey or a code app is also shown there."),
        ],
        why: ctrans("To protect your account."),
        who: ctrans("Staff who manage users."),
        kept: ctrans("Not deleted automatically."),
    },
    {
        icon: "fal fa-users",
        title: ctrans("Who is online"),
        what: [
            ctrans("While Aiku is open, your colleagues can see that you are online and which page you have open at that moment, together with your status, focus mode and the date you are away until. The reason for being away is never shown."),
        ],
        why: ctrans("So people know who is around and who is working on the same thing."),
        who: ctrans("Your colleagues."),
        kept: ctrans("Not stored. The page you have open is only shown live, and the time you were last active is forgotten after two hours. Aiku keeps no history of when anybody was online."),
    },
    {
        icon: "fal fa-history",
        title: ctrans("The changes you make"),
        what: [
            ctrans("When you create or change something (an order, a product, a customer), Aiku saves who did it, when, what changed, and the IP address, browser and page it was done from."),
        ],
        why: ctrans("So a mistake can be traced and put right."),
        who: ctrans("Anyone who can see that record, in its History tab."),
        kept: ctrans("Kept. After some months, the history of older orders, invoices and deliveries is moved to an archive, not deleted."),
    },
    {
        icon: "fal fa-bug",
        title: ctrans("Errors and speed"),
        what: [
            ctrans("When a page fails or is slow, a technical report is sent to our error and speed monitoring. Aiku does not add your name or email to these reports."),
            ctrans("The servers also keep a technical trace of each request, with your user number and IP address."),
        ],
        why: ctrans("To find and fix errors and slow pages."),
        who: ctrans("The technical team."),
        kept: ctrans("Request traces are deleted after 14 days."),
    },
    {
        icon: "fal fa-comments",
        title: ctrans("Verba"),
        what: [
            ctrans("Your messages, reactions and files are saved as part of the conversation, with the time you last read it. That you are typing is shown live and never saved."),
            ctrans("Direct messages and private conversations can only be read by the people in them. The one exception is a legal obligation or a formal investigation: an administrator must ask, a second administrator must approve, access lasts 72 hours, every look is logged, and you are told unless the law forbids it."),
            ctrans("Messages from Slack are copied into Verba so they can be read here. The same rule applies: a private conversation is for the people in it."),
            ctrans("A call is recorded only when someone presses Record. The recording is turned into a written transcript and a summary, which are kept. The audio is deleted once that is done, unless the person who started the recording chose to keep it for a set number of months."),
        ],
        why: ctrans("So conversations and decisions can be found again."),
        who: ctrans("The people in the conversation. For a recorded call, the people recorded and the members of that conversation."),
        kept: ctrans("Messages, transcripts and summaries are kept."),
    },
]

const protections = [
    ctrans("Access goes by role. Each kind of information on this page can only be seen by the people named next to it."),
    ctrans("Looking at someone's private conversations needs two administrators, lasts 72 hours and leaves a record of every look."),
    ctrans("What people do in Aiku is logged for everyone, administrators included."),
    ctrans("The connection between your device and Aiku is always encrypted."),
    ctrans("Your password is stored scrambled, so nobody can read it, and you can protect your sign-in with a passkey or two-factor authentication."),
    ctrans("Aiku is backed up, and restoring from the backups is rehearsed."),
    ctrans("None of this is sold. It is used to run and improve Aiku."),
    ctrans("A few outside services process some of it so that Aiku works: error and speed monitoring, Slack, and the AI services that transcribe recorded calls and power the assistants."),
]
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />

    <div class="max-w-3xl space-y-4 p-4 text-sm text-gray-700">
        <div class="rounded-lg border bg-white p-4">
            <p>{{ ctrans("Aiku is a work tool. This page lists what it records about how you use it, why, who can see it and for how long. It covers Aiku in the browser.") }}</p>
            <p class="mt-2 font-medium text-gray-900">{{ ctrans("Aiku never records your screen, your mouse movements or your keystrokes.") }}</p>
            <p class="mt-2">{{ ctrans("What you save in Aiku, such as an order, a note or a message, is stored as part of the work.") }}</p>
        </div>

        <section v-for="section in sections" :key="section.title" class="rounded-lg border bg-white p-4">
            <h2 class="flex items-center gap-x-2 text-base font-semibold text-gray-900">
                <FontAwesomeIcon :icon="section.icon" fixed-width class="text-gray-400" aria-hidden="true" />
                {{ section.title }}
            </h2>
            <p v-for="paragraph in section.what" :key="paragraph" class="mt-2">{{ paragraph }}</p>
            <dl class="mt-3 grid grid-cols-1 gap-x-4 gap-y-1 border-t pt-3 text-xs sm:grid-cols-[7rem_1fr]">
                <dt class="font-medium text-gray-500">{{ ctrans("Why") }}</dt>
                <dd>{{ section.why }}</dd>
                <dt class="font-medium text-gray-500">{{ ctrans("Who can see it") }}</dt>
                <dd>{{ section.who }}</dd>
                <dt class="font-medium text-gray-500">{{ ctrans("How long") }}</dt>
                <dd>{{ section.kept }}</dd>
            </dl>
        </section>

        <section class="rounded-lg border bg-white p-4">
            <h2 class="flex items-center gap-x-2 text-base font-semibold text-gray-900">
                <FontAwesomeIcon icon="fal fa-shield-check" fixed-width class="text-gray-400" aria-hidden="true" />
                {{ ctrans("How it is protected") }}
            </h2>
            <ul class="mt-2 list-disc space-y-1 pl-5">
                <li v-for="protection in protections" :key="protection">{{ protection }}</li>
            </ul>
        </section>

        <p class="px-1 text-xs text-gray-500">
            {{ ctrans("A question about any of this?") }}
            <Link :href="route('grp.tickets.create')" class="font-medium text-gray-700 underline hover:text-gray-900">{{ ctrans("Raise a ticket") }}</Link>
        </p>
    </div>
</template>
