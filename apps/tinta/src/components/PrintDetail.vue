<script setup lang="ts">
import { computed } from "vue"
import { exactTimeOf, t } from "../i18n"
import { cancelPrint, printAgain, station } from "../station/station"
import type { Print } from "../station/types"
import { kindLook, lookOf, reasonText, stepLook } from "../station/wording"
import AppIcon from "./AppIcon.vue"

const props = defineProps<{ print: Print, isNext: boolean }>()

const kind = computed(() => kindLook[props.print.kind])
const look = computed(() => lookOf(props.print, props.isNext))
</script>

<template>
    <div class="detail">
        <header>
            <span class="tile"><AppIcon :name="kind.icon" /></span>
            <div><h2>{{ kind.name() }}</h2><span class="muted">{{ print.reference }}</span></div>
        </header>

        <div class="outcome" :class="look.tone">
            <div class="outcome-name" :class="`tone-${look.tone}`"><AppIcon :name="look.icon" />{{ look.name }}</div>
            <div v-if="print.reason">{{ reasonText[print.reason]() }}</div>
        </div>

        <button v-if="print.state === 'waiting'" type="button" class="button" @click="cancelPrint(print)"><AppIcon name="cancel" />{{ t("Cancel this print") }}</button>
        <template v-else-if="print.state !== 'printing'">
            <div v-if="!station?.isOnline && !print.canPrintAgain" class="muted">{{ t("You can print it again when the internet is back.") }}</div>
            <div v-else-if="print.isAskedAgain" class="asked-again" role="status"><AppIcon name="sent" />{{ t("Asked for again") }}</div>
            <div v-else-if="!print.canPrintAgain" class="muted">{{ t("Print it again from aiku.") }}</div>
            <button v-else type="button" class="button" :class="{ go: print.state === 'didNotPrint' }" @click="printAgain(print)"><AppIcon name="again" />{{ t("Print again") }}</button>
        </template>

        <dl>
            <div><dt><AppIcon name="printer" />{{ t("Printer") }}</dt><dd>{{ print.printer }}</dd></div>
            <div v-if="print.paper"><dt><AppIcon name="paperRoll" />{{ t("Paper") }}</dt><dd>{{ print.paper }}</dd></div>
            <div v-if="print.askedBy"><dt><AppIcon name="person" />{{ t("Asked by") }}</dt><dd>{{ print.askedBy }}</dd></div>
        </dl>

        <section>
            <h3>{{ t("What happened") }}</h3>
            <ol>
                <li v-for="(step, index) in print.steps" :key="index" :class="stepLook[step.kind].tone ? `tone-${stepLook[step.kind].tone}` : 'neutral'">
                    <span class="mark" />
                    <span :class="{ plain: !stepLook[step.kind].tone }">{{ stepLook[step.kind].text() }}</span>
                    <time class="muted" :datetime="step.at">{{ exactTimeOf(step.at) }}</time>
                </li>
            </ol>
        </section>
    </div>
</template>

<style scoped>
.detail {
    display: flex;
    flex-direction: column;
    gap: 20px;
}

header {
    display: flex;
    align-items: center;
    gap: 13px;
}

header .tile {
    width: 48px;
    height: 48px;
    font-size: 28px;
}

.outcome {
    display: flex;
    flex-direction: column;
    gap: 5px;
    padding: 14px;
    border-radius: 10px;
    background: var(--soft);
}

.outcome.good {
    background: var(--good-bg);
}

.outcome.amber {
    background: var(--amber-bg);
}

.outcome.bad {
    background: var(--bad-bg);
}

.outcome-name {
    display: flex;
    align-items: center;
    gap: 9px;
    font-size: 16px;
    font-weight: 900;
}

.outcome-name .icon {
    font-size: 22px;
}

.asked-again {
    display: flex;
    align-items: center;
    gap: 10px;
    min-height: 42px;
    padding: 9px 12px;
    border-radius: 8px;
    background: var(--good-bg);
    color: var(--good);
    font-weight: 700;
}

.asked-again .icon {
    font-size: 20px;
}

dl {
    display: flex;
    flex-direction: column;
    gap: 11px;
    margin: 0;
}

dl div {
    display: flex;
    justify-content: space-between;
    gap: 12px;
}

dt {
    display: flex;
    align-items: center;
    gap: 10px;
    color: var(--muted);
}

dt .icon {
    font-size: 19px;
}

dd {
    margin: 0;
    text-align: right;
}

section {
    padding-top: 18px;
    border-top: 1px solid var(--line);
}

ol {
    margin: 12px 0 0;
    padding: 0;
    list-style: none;
}

li {
    position: relative;
    display: grid;
    grid-template-columns: 14px 1fr auto;
    gap: 12px;
    padding-bottom: 14px;
    font-weight: 700;
}

li:last-child {
    padding-bottom: 0;
}

li:not(:last-child)::before {
    content: "";
    position: absolute;
    left: 6px;
    top: 19px;
    bottom: -3px;
    width: 2px;
    background: var(--line-strong);
}

.mark {
    width: 10px;
    height: 10px;
    margin: 5px 2px;
    border-radius: 50%;
    background: currentColor;
}

.neutral .mark {
    background: var(--line-strong);
}

.plain,
time {
    font-weight: 400;
}
</style>
