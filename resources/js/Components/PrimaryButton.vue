<template>
    <!-- <button
        class="inline-flex px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-ceter text-xs dark:text-white-800  hover:text-gray-800  uppercase  hover:bg-gray-700 dark:hover:bg-white focus:bg-gray-700 text-white active:bg-gray-900 dark:active:bg-gray-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:focus:ring-offset-gray-800 transition ease-in-out duration-150  flex w-full block"
    > -->
    <button
        class="w-full  px-4 py-2 bg-gray-800 border border-transparent rounded-md dark:text-white-800  hover:text-gray-800 disabled:bg-red-100 disabled:text-gray-700  disabled:bg-blue-700  hover:bg-gray-700 dark:hover:bg-white focus:bg-gray-700 text-white active:bg-gray-900 dark:active:bg-gray-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition"
    >
        <slot />
    </button>
</template>
