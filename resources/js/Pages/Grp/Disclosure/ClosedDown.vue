<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 12 Sep 2023 18:56:56 Malaysia Time, Pantai Lembeng, Bali, Indonesia
  - Copyright (c) 2023, Raul A Perusquia Flores
  -->

<template>

    <main class="grid min-h-full place-items-center bg-white px-6 py-24 sm:py-32 lg:px-8">
        <div class="text-center">
            <p class="text-6xl	">🛑</p>
            <h1 class="mt-4 text-3xl font-bold tracking-tight text-gray-900 sm:text-5xl">{{ ctrans("Closed down") }}</h1>
            <p class="mt-6 text-base leading-7 text-gray-600">{{ ctrans("Thank you very much") }}</p>

        </div>
    </main>
</template>

<script setup lang="ts">
import { ctrans } from "@/Composables/useTrans"
</script>
