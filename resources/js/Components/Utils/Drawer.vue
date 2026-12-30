<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-29 09:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import Dialog from "@/Components/Utils/Dialog.vue"

withDefaults(defineProps<{
    position?: "left" | "right" | "bottom"
    dismissable?: boolean
    showCloseIcon?: boolean
}>(), {
    position: "left",
    dismissable: true,
    showCloseIcon: true,
})
</script>

<template>
    <Dialog :class="['aiku-drawer', `aiku-drawer-${position}`]" :position="position" :dismissableMask="dismissable" :closable="showCloseIcon" :draggable="false">
        <template v-if="$slots.header" #header>
            <slot name="header" />
        </template>
        <slot />
        <template v-if="$slots.footer" #footer>
            <slot name="footer" />
        </template>
    </Dialog>
</template>

<style>
:where(.aiku-drawer) {
    width: 20rem;
    max-width: 100vw;
    height: 100%;
}

:where(.aiku-drawer-bottom) {
    width: 100%;
    height: 10rem;
}

.aiku-dialog-mask .aiku-drawer.aiku-drawer.aiku-drawer.aiku-drawer {
    margin: 0;
}

.aiku-drawer.aiku-drawer.aiku-drawer {
    max-height: 100%;
    border-width: 0;
    border-radius: 0;
}

.aiku-drawer.aiku-drawer.aiku-drawer.aiku-drawer-left {
    border-right-width: 1px;
}

.aiku-drawer.aiku-drawer.aiku-drawer.aiku-drawer-right {
    border-left-width: 1px;
}

.aiku-drawer.aiku-drawer.aiku-drawer.aiku-drawer-bottom {
    border-top-width: 1px;
}

.aiku-drawer.aiku-drawer .aiku-dialog-header {
    padding: 1.25rem;
}

.aiku-drawer.aiku-drawer .aiku-dialog-title {
    font-size: 1.5rem;
}

.aiku-drawer.aiku-drawer .aiku-dialog-footer {
    display: block;
    padding: 1.25rem;
}

.aiku-drawer-left {
    --drawer-outside: translate3d(-100%, 0, 0);
}

.aiku-drawer-right {
    --drawer-outside: translate3d(100%, 0, 0);
}

.aiku-drawer-bottom {
    --drawer-outside: translate3d(0, 100%, 0);
}

.aiku-drawer.aiku-drawer.aiku-dialog-enter-active {
    animation: aiku-drawer-enter 500ms cubic-bezier(0.32, 0.72, 0, 1);
}

.aiku-drawer.aiku-drawer.aiku-dialog-leave-active {
    animation: aiku-drawer-leave 500ms cubic-bezier(0.32, 0.72, 0, 1);
}

@keyframes aiku-drawer-enter {
    from {
        transform: var(--drawer-outside);
    }
}

@keyframes aiku-drawer-leave {
    to {
        transform: var(--drawer-outside);
    }
}

@media (prefers-reduced-motion: reduce) {
    .aiku-drawer.aiku-drawer.aiku-dialog-enter-active,
    .aiku-drawer.aiku-drawer.aiku-dialog-leave-active {
        animation-duration: 1ms;
    }
}
</style>
