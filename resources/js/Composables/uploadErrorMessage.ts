export const uploadErrorMessage = (error: any, fallback: string): string => {
    const firstFieldError = Object.values<string[]>(error?.response?.data?.errors ?? {}).flat()[0]

    return firstFieldError || error?.response?.data?.message || fallback
}
