<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-31 09:59
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<template>
    <div class="flex flex-col gap-2 rounded-xl bg-white p-5 text-slate-700 shadow">
        <div class="text-xl font-medium">
            <slot name="title" />
        </div>
        <slot name="content" />
    </div>
</template>
