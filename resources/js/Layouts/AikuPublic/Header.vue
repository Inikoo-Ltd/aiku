<script setup lang='ts'>
import { ctrans } from '@/Composables/useTrans'
import { usePage } from "@inertiajs/vue3"
import { ref } from 'vue'
import { Dialog, DialogPanel } from '@headlessui/vue'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { faTimes, faBars, faChevronDown } from '@fal'
import { library } from '@fortawesome/fontawesome-svg-core'
library.add(faTimes, faBars, faChevronDown)

const grpDomain = usePage().props.grpDomain

const isMobileMenuOpen = ref(false)

const dropdownCompanies = [
    { name: 'About us', href: '#', description: 'Learn more about our company values and mission to empower others' },
    { name: 'Careers', href: '#', description: 'Looking for you next career opportunity? See all of our open positions' },
    {
        name: 'Support',
        href: '#',
        description: 'Get in touch with our dedicated support team or reach out on our community forums',
    },
    { name: 'Blog', href: '#', description: 'Read our latest announcements and get perspectives from our team' },
]

</script>

<template>
    <header class="bg-white absolute inset-x-0 top-0 z-50">
        <nav class="mx-auto flex max-w-7xl items-center justify-between p-3 lg:px-8" aria-label="Global">
            <!-- Logo: Aiku -->
            <div class="flex lg:flex-1">
                <a href="#" class="-m-1.5 p-1.5">
                    <span class="sr-only">Aiku</span>
                    <img class="h-8 w-auto" src="/art/logo.svg" alt="" />
                </a>
            </div>

        </nav>

        <!-- Mobile: Right sidebar -->
        <Dialog as="div" class="lg:hidden" @close="isMobileMenuOpen = false" :open="isMobileMenuOpen">
            <div class="fixed inset-0 z-50" />
            <DialogPanel
                class="fixed inset-y-0 right-0 z-50 w-full overflow-y-auto bg-white px-6 py-6 sm:max-w-sm sm:ring-1 sm:ring-gray-900/10">
                <div class="flex items-center justify-between">
                    <a href="#" class="-m-1.5 p-1.5">
                        <span class="sr-only">Your Company</span>
                        <img class="h-8 w-auto" src="/art/logo.svg" alt="" />
                    </a>
                    <button type="button" class="-m-2.5 rounded-md p-2.5 text-gray-700" @click="isMobileMenuOpen = false">
                        <span class="sr-only">Close menu</span>
                        <FontAwesomeIcon icon='fal fa-times' class='h-6 aspect-square' fixed-width aria-hidden='true' />
                    </button>
                </div>
                <div class="mt-6 flow-root">
                    <div class="-my-6 divide-y divide-gray-500/10">
                        <div class="space-y-2 py-6">
                            <a href="#" class="-mx-3 block rounded-lg px-3 py-2 text-base font-semibold leading-7 text-gray-700 hover:bg-gray-50">
                                Home
                            </a>
                        </div>
                        
                        <div class="py-6">
                            <a :href="grpDomain"
                                class="bg-indigo-600 rounded px-3 py-1.5 font-semibold leading-none text-white hover:bg-indigo-700">
                                {{ ctrans('Log in') }}
                            </a>
                        </div>
                    </div>
                </div>
            </DialogPanel>
        </Dialog>
    </header>
</template>
