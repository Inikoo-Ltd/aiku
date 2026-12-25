import { lazyComponent } from "@/Composables/lazyComponent"

const loadDatePicker = () => import("@vuepic/vue-datepicker")

export const TableDatePicker: any = lazyComponent(() => loadDatePicker().then(({ VueDatePicker }) => VueDatePicker))

export const prefetchTableDatePicker = () => {
    loadDatePicker().then(() => TableDatePicker.__asyncLoader()).catch(() => {})
}
