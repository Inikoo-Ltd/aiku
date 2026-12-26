import { ctrans } from "@/Composables/useTrans"

export const irisVariable = [
    {
        get label() { return ctrans("Name") },
        value: "name",
    },
    {
        get label() { return ctrans("Username") },
        value: "username",
    },
    {
        get label() { return ctrans("Email") },
        value: "email",
    },
    {
        get label() { return ctrans("Favourites count") },
        value: "favourites_count",
    },
    {
        get label() { return ctrans("Cart count") },
        value: "cart_count",
    },
    {
        get label() { return ctrans("Cart amount") },
        value: "cart_amount",
    },
]

export const mergetags = [
    {
        name: 'First Name',
        value: '[first-name]'
    }, {
        name: 'Last Name',
        value: '[last-name]'
    }, {
        name: 'Email',
        value: '[email]'
    }, {
        name: 'Latest order date',
        value: '[order-date]'
    }
]