<script setup lang="ts">
import { computed, nextTick, ref, watch } from "vue"
import { localeTag, t } from "../i18n"
import { faArrowLeft, faTimes } from "../icons"
import { closeWhatsNew, whatsNew, whatsNewEntries, type WhatsNewEntry, type WhatsNewTone } from "../state/whatsNew"
import Icon from "./Icon.vue"
import VerbaLogo from "./VerbaLogo.vue"

const TONES: Record<WhatsNewTone, string> = {
    accent: "var(--desk-accent)",
    green: "#1f9d55",
    amber: "#d48806",
    sky: "#0d8bd1",
    pink: "#d63384",
    red: "#d9363e",
}

const body = ref<HTMLElement | null>(null)

const current = computed(() => whatsNewEntries.find((entry) => entry.version === whatsNew.version) ?? whatsNewEntries[0] ?? null)
const shown = computed<WhatsNewEntry[]>(() => (whatsNew.showsAll ? whatsNewEntries : current.value ? [current.value] : []))
const hasEarlier = computed(() => whatsNewEntries.length > 1)

const dateOf = (date: string) => new Intl.DateTimeFormat(localeTag(), { day: "numeric", month: "short", year: "numeric" }).format(new Date(`${date}T12:00:00`))
const toneOf = (tone?: WhatsNewTone | null) => TONES[tone ?? "accent"] ?? TONES.accent

function showEarlier(showsAll: boolean) {
    whatsNew.showsAll = showsAll
    void nextTick(() => body.value?.scrollTo({ top: 0 }))
}

function onKey(event: KeyboardEvent) {
    if (event.key === "Escape") {
        event.stopPropagation()
        closeWhatsNew()
    }
}

watch(() => whatsNew.isOpen, (isOpen) => {
    if (isOpen) {
        window.addEventListener("keydown", onKey, true)
    } else {
        window.removeEventListener("keydown", onKey, true)
    }
})
</script>

<template>
    <Teleport to="body">
        <Transition name="whats-new">
            <div v-if="whatsNew.isOpen && current" class="backdrop" @click.self="closeWhatsNew">
                <section class="dialog" role="dialog" aria-modal="true" aria-labelledby="whats-new-title">
                    <header class="head">
                        <button v-if="whatsNew.showsAll" type="button" class="icon-button back" :aria-label="t('Back to the latest update')" @click="showEarlier(false)"><Icon :icon="faArrowLeft" /></button>
                        <div class="head-text">
                            <h2 id="whats-new-title">{{ whatsNew.showsAll ? t("Earlier updates") : t("What's new") }}</h2>
                            <span v-if="!whatsNew.showsAll">{{ dateOf(current.date) }}</span>
                        </div>
                        <button type="button" class="icon-button" :aria-label="t('Close')" @click="closeWhatsNew"><Icon :icon="faTimes" /></button>
                    </header>

                    <div ref="body" class="body">
                        <article v-for="entry in shown" :key="entry.version" class="entry">
                            <img v-if="entry.image" class="hero" :src="`/whats-new/${entry.image}`" alt="">
                            <div v-else class="hero banner">
                                <VerbaLogo class="logo" />
                                <div>
                                    <strong>{{ entry.title }}</strong>
                                    <span>{{ t("Verba :version", { version: entry.version }) }}<template v-if="whatsNew.showsAll"> · {{ dateOf(entry.date) }}</template></span>
                                </div>
                            </div>

                            <section v-for="section in entry.sections" :key="section.heading" class="part" :style="{ '--tone': toneOf(section.tone) }">
                                <h3>{{ section.heading }}</h3>
                                <ul>
                                    <li v-for="(item, index) in section.items" :key="index"><strong v-if="item.lead">{{ item.lead }}</strong> {{ item.text }}</li>
                                </ul>
                            </section>
                        </article>
                    </div>

                    <footer v-if="hasEarlier && !whatsNew.showsAll" class="foot">
                        {{ t("Missed an update?") }} <button type="button" class="link" @click="showEarlier(true)">{{ t("See earlier updates") }}</button>
                    </footer>
                </section>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.backdrop {
    position: fixed;
    inset: 0;
    z-index: 190;
    display: grid;
    place-items: center;
    padding: 24px;
    background: rgba(10, 10, 14, 0.55);
}

.whats-new-enter-active,
.whats-new-leave-active {
    transition: opacity 0.2s var(--ease-out);
}

.whats-new-enter-active .dialog,
.whats-new-leave-active .dialog {
    transition: transform 0.24s var(--ease-out);
}

.whats-new-enter-from,
.whats-new-leave-to {
    opacity: 0;
}

.whats-new-enter-from .dialog,
.whats-new-leave-to .dialog {
    transform: translateY(10px) scale(0.98);
}

.dialog {
    width: min(460px, 100%);
    max-height: min(720px, 100%);
    display: flex;
    flex-direction: column;
    border-radius: 12px;
    background: var(--surface);
    color: var(--chat-text);
    box-shadow: 0 24px 60px rgba(0, 0, 0, 0.4);
    overflow: hidden;
}

.head {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    padding: 18px 16px 12px 20px;
}

.head-text {
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 2px;
}

h2 {
    margin: 0;
    font-size: 16px;
    font-weight: 900;
    letter-spacing: 0.04em;
    text-transform: uppercase;
}

.head-text span {
    font-size: 12px;
    color: var(--chat-muted);
}

.back {
    margin: -4px 0 0 -8px;
}

.body {
    flex: 1;
    overflow: auto;
    padding: 0 20px 18px;
}

.entry + .entry {
    margin-top: 26px;
    padding-top: 22px;
    border-top: 1px solid var(--chat-line);
}

.hero {
    display: block;
    width: 100%;
    border-radius: 8px;
}

.banner {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 22px 20px;
    background:
        radial-gradient(circle at 85% 20%, color-mix(in srgb, #fff 22%, transparent) 0 18%, transparent 19%),
        radial-gradient(circle at 70% 110%, color-mix(in srgb, #fff 14%, transparent) 0 30%, transparent 31%),
        linear-gradient(135deg, var(--desk-accent), color-mix(in srgb, var(--desk-accent) 55%, #1b1530));
    color: #fff;
}

.banner .logo {
    font-size: 42px;
    flex: none;
}

.banner div {
    display: flex;
    flex-direction: column;
    gap: 3px;
}

.banner strong {
    font-size: 18px;
    font-weight: 900;
    line-height: 1.2;
}

.banner span {
    font-size: 12px;
    opacity: 0.85;
}

.part {
    margin-top: 20px;
}

h3 {
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 0 0 10px;
    color: var(--tone);
    font-size: 13px;
    font-weight: 900;
    letter-spacing: 0.03em;
    text-transform: uppercase;
}

h3::after {
    content: "";
    flex: 1;
    height: 1px;
    background: color-mix(in srgb, var(--tone) 45%, transparent);
}

ul {
    margin: 0;
    padding-left: 18px;
    display: flex;
    flex-direction: column;
    gap: 10px;
    font-size: 14px;
    line-height: 1.5;
    color: var(--chat-text-soft);
}

li::marker {
    color: var(--chat-muted);
}

li strong {
    color: var(--chat-text);
    font-weight: 800;
}

.foot {
    padding: 12px 20px;
    border-top: 1px solid var(--chat-line);
    background: var(--surface-soft);
    font-size: 12px;
    color: var(--chat-muted);
}

.link {
    padding: 0;
    border: none;
    background: none;
    color: var(--link, var(--desk-accent));
    font: inherit;
    cursor: pointer;
}

.link:hover {
    text-decoration: underline;
}
</style>
