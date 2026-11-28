<script setup>
import { computed, ref, watch } from 'vue'

const props = defineProps({
  modelValue: [String, Number],
  options: {
    type: Array,
    required: true
  },
  optionLabel: {
    type: String,
    default: 'name'
  },
  optionValue: {
    type: String,
    default: 'id'
  },
  placeholder: {
    type: String,
    default: 'Buscar...'
  }
})

const emit = defineEmits(['update:modelValue'])

const query = ref('')
const showOptions = ref(false)

const filtered = computed(() => {
  if (!query.value) return props.options
  return props.options.filter(item =>
    String(item[props.optionLabel]).toLowerCase().includes(query.value.toLowerCase())
  )
})

watch(
  () => props.modelValue,
  (newVal) => {
    const selected = props.options.find(item => item[props.optionValue] === newVal)
    if (selected) {
      query.value = selected[props.optionLabel]
    }
  },
  { immediate: true }
)

function select(item) {
  emit('update:modelValue', item[props.optionValue])
  query.value = item[props.optionLabel]
  showOptions.value = false
}
</script>

<template>
  <div class="relative">
    <input
      type="text"
      v-model="query"
      :placeholder="placeholder"
      class="w-full border border-gray-300 px-4 py-2 rounded-md shadow-sm focus:ring focus:ring-blue-200"
      @focus="showOptions = true"
    />

    <ul
      v-show="showOptions && filtered.length > 0"
      class="absolute z-10 w-full bg-white border border-gray-300 mt-1 max-h-60 overflow-y-auto rounded shadow-md"
    >
      <li
        v-for="item in filtered"
        :key="item[optionValue]"
        class="px-4 py-2 hover:bg-blue-100 cursor-pointer"
        @click="select(item)"
      >
        {{ item[optionLabel] }}
      </li>
    </ul>
  </div>
</template>
