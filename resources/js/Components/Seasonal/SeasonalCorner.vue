<script setup lang="ts">
import { computed, type Component } from "vue"
import { seasonalOccasionsOn } from "@/Composables/useSeason"
import ChristmasTree from "@/Components/Seasonal/ChristmasTree.vue"
import NativityScene from "@/Components/Seasonal/NativityScene.vue"
import NewYearFireworks from "@/Components/Seasonal/NewYearFireworks.vue"
import ThreeKingsCrowns from "@/Components/Seasonal/ThreeKingsCrowns.vue"
import ChineseLantern from "@/Components/Seasonal/ChineseLantern.vue"
import GalunganPenjor from "@/Components/Seasonal/GalunganPenjor.vue"
import NyepiGate from "@/Components/Seasonal/NyepiGate.vue"
import EidKetupat from "@/Components/Seasonal/EidKetupat.vue"
import HoliColours from "@/Components/Seasonal/HoliColours.vue"
import EasterEggs from "@/Components/Seasonal/EasterEggs.vue"
import CandlemasCrepe from "@/Components/Seasonal/CandlemasCrepe.vue"
import FatThursdayDoughnut from "@/Components/Seasonal/FatThursdayDoughnut.vue"
import MartisorTassels from "@/Components/Seasonal/MartisorTassels.vue"
import OrthodoxEasterEggs from "@/Components/Seasonal/OrthodoxEasterEggs.vue"
import RevolutionDayCockade from "@/Components/Seasonal/RevolutionDayCockade.vue"
import WitchesNightBonfire from "@/Components/Seasonal/WitchesNightBonfire.vue"
import MidsummerWreath from "@/Components/Seasonal/MidsummerWreath.vue"
import StStephenBread from "@/Components/Seasonal/StStephenBread.vue"
import StGeorgeShield from "@/Components/Seasonal/StGeorgeShield.vue"
import YorkshireRose from "@/Components/Seasonal/YorkshireRose.vue"
import BonfireNightRocket from "@/Components/Seasonal/BonfireNightRocket.vue"
import FreedomDayCarnation from "@/Components/Seasonal/FreedomDayCarnation.vue"
import CarnivalMask from "@/Components/Seasonal/CarnivalMask.vue"
import IndependenceSunflower from "@/Components/Seasonal/IndependenceSunflower.vue"
import ValentineHeart from "@/Components/Seasonal/ValentineHeart.vue"
import MothersDayTulips from "@/Components/Seasonal/MothersDayTulips.vue"
import IndependenceBell from "@/Components/Seasonal/IndependenceBell.vue"
import HalloweenPumpkin from "@/Components/Seasonal/HalloweenPumpkin.vue"
import DayOfTheDeadSkull from "@/Components/Seasonal/DayOfTheDeadSkull.vue"
import DragonBoat from "@/Components/Seasonal/DragonBoat.vue"
import MidAutumnMooncake from "@/Components/Seasonal/MidAutumnMooncake.vue"
import DashainKite from "@/Components/Seasonal/DashainKite.vue"
import TiharGarland from "@/Components/Seasonal/TiharGarland.vue"
import DiwaliLamp from "@/Components/Seasonal/DiwaliLamp.vue"
import RepublicDayTrails from "@/Components/Seasonal/RepublicDayTrails.vue"
import MidsummerMaypole from "@/Components/Seasonal/MidsummerMaypole.vue"
import FerragostoUmbrella from "@/Components/Seasonal/FerragostoUmbrella.vue"
import LuciaCrown from "@/Components/Seasonal/LuciaCrown.vue"

const props = defineProps<{
    wide: boolean
    micro: boolean
    date?: Date
}>()

const drawings: Record<string, Component> = {
    "christmas": ChristmasTree,
    "new-year": NewYearFireworks,
    "three-kings": ThreeKingsCrowns,
    "galungan": GalunganPenjor,
    "chinese-new-year": ChineseLantern,
    "nyepi": NyepiGate,
    "eid-al-fitr": EidKetupat,
    "holi": HoliColours,
    "easter": EasterEggs,
    "candlemas": CandlemasCrepe,
    "fat-thursday": FatThursdayDoughnut,
    "martisor": MartisorTassels,
    "orthodox-easter": OrthodoxEasterEggs,
    "revolution-day": RevolutionDayCockade,
    "witches-night": WitchesNightBonfire,
    "midsummer": MidsummerWreath,
    "st-stephen": StStephenBread,
    "pancake-day": CandlemasCrepe,
    "st-george": StGeorgeShield,
    "yorkshire-day": YorkshireRose,
    "bonfire-night": BonfireNightRocket,
    "freedom-day": FreedomDayCarnation,
    "carnival": CarnivalMask,
    "ukraine-independence": IndependenceSunflower,
    "valentines-day": ValentineHeart,
    "mothers-day": MothersDayTulips,
    "mexico-independence": IndependenceBell,
    "halloween": HalloweenPumpkin,
    "day-of-the-dead": DayOfTheDeadSkull,
    "dragon-boat": DragonBoat,
    "mid-autumn": MidAutumnMooncake,
    "dashain": DashainKite,
    "tihar": TiharGarland,
    "diwali": DiwaliLamp,
    "republic-day": RepublicDayTrails,
    "swedish-midsummer": MidsummerMaypole,
    "ferragosto": FerragostoUmbrella,
    "lucia": LuciaCrown,
}

const occasions = computed(() => seasonalOccasionsOn(props.date).filter((key) => key in drawings))

const drawingOrder = Object.keys(drawings)

const shownOccasions = computed(() => (props.wide ? occasions.value : occasions.value.slice(0, props.micro ? 1 : 2))
    .slice()
    .sort((first, second) => drawingOrder.indexOf(first) - drawingOrder.indexOf(second)))

const drawingHeight = computed(() => (props.micro || (!props.wide && shownOccasions.value.length > 1) ? "h-6" : "h-9"))
</script>

<template>
    <div v-if="occasions.length" class="pointer-events-none flex shrink-0 items-end justify-center" :class="wide ? 'gap-x-3' : 'gap-x-1'" aria-hidden="true">
        <template v-for="occasion in shownOccasions" :key="occasion">
            <NativityScene v-if="occasion === 'christmas' && wide" class="block h-6" />
            <component :is="drawings[occasion]" class="block" :class="drawingHeight" />
        </template>
    </div>
</template>
