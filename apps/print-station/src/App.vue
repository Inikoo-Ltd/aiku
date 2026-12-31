<script setup lang="ts">
import { ref, watch } from "vue"
import ConnectScreen from "./components/ConnectScreen.vue"
import PrintersPage from "./components/PrintersPage.vue"
import PrintsPage from "./components/PrintsPage.vue"
import SetupPage from "./components/SetupPage.vue"
import SideBar, { type PageName } from "./components/SideBar.vue"
import StatusBanner from "./components/StatusBanner.vue"
import TitleBar from "./components/TitleBar.vue"
import { station } from "./station/station"

const page = ref<PageName>("prints")

watch(() => station.value === null, () => {
    page.value = "prints"
})
</script>

<template>
    <div class="window">
        <TitleBar />
        <div class="body">
            <template v-if="station">
                <SideBar v-model="page" />
                <main>
                    <StatusBanner />
                    <PrintsPage v-if="page === 'prints'" />
                    <PrintersPage v-else-if="page === 'printers'" />
                    <SetupPage v-else />
                </main>
            </template>
            <ConnectScreen v-else />
        </div>
    </div>
</template>

<style scoped>
.window {
    height: 100%;
    display: flex;
    flex-direction: column;
}

.body {
    flex: 1;
    min-height: 0;
    display: flex;
    overflow: auto;
}

main {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
}
</style>
