import { routeType } from '@/types/route'
import { Button } from '@/types/Button'

export interface Action {
    key: string
    type?: string  // undefined (button) | button | buttonGroup
    icon?: string | string[]
    label?: string
    iconRight?: string | string[]
    style?: string
    size?: string
    route?: routeType
    href?: routeType  // Safety for old code, should be in 'route' 
    tooltip?: string
    target?: string  // '_blank'
    disabled?: boolean  // To open modal purpose in page heading (Fulfilment - Customer - Add delivery)
    fullLoading?: boolean   // true: make the loading endless
    requireReason?: { title: string; message: string; field: string; min_length: number } | null  // a confirmation where a reason must be written first
    
    button?: Button[]  // The button will separate
    buttonGroup?: Button[]  // The button will in same group
}