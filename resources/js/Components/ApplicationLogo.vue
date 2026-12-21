<template>
    <!--
        SmartBooking mark: a calendar with a confirmed slot.
        Draws in `currentColor`, so size it with width/height classes and colour it with a text-* class.
    -->
    <svg viewBox="0 0 100 100" fill="none" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="SmartBooking">
        <!-- Calendar body -->
        <rect x="14" y="22" width="72" height="66" rx="20" fill="currentColor" fill-opacity="0.16"
            stroke="currentColor" stroke-width="7" />

        <!-- Binder rings -->
        <path d="M34 12V30M66 12V30" stroke="currentColor" stroke-width="8" stroke-linecap="round" />

        <!-- Confirmed slot -->
        <path d="M33 57L45 69L67 45" stroke="currentColor" stroke-width="9" stroke-linecap="round"
            stroke-linejoin="round" />
    </svg>
</template>
