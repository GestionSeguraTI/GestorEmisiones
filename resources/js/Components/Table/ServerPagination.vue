<script setup>
import { computed } from 'vue'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { faChevronLeft, faChevronRight } from '@fortawesome/free-solid-svg-icons'

const props = defineProps({
  pagination: {
    type: Object,
    required: true
  },
  perPageOptions: {
    type: Array,
    default: () => [10, 15, 20, 50, 100]
  },
  currentPerPage: {
    type: [Number, String],
    default: 10
  },
  onEachSide: {
    type: Number,
    default: 1
  }
})

const emit = defineEmits(['update:perPage', 'navigate'])

const availablePerPageOptions = computed(() => {
  const options = Array.isArray(props.perPageOptions) ? [...props.perPageOptions] : [10, 20, 50, 100]
  const current = Number(props.currentPerPage)
  if (current && !options.includes(current)) {
    options.push(current)
    options.sort((a, b) => a - b)
  }
  return options
})

function onPerPageChange(e) {
  const value = parseInt(e.target.value, 10)
  emit('update:perPage', value)
}

function onPageClick(url) {
  if (!url) return
  emit('navigate', url)
}

function isPrev(link, idx) {
  if (link?.isPrev) return true
  if (idx === 0) return true
  const label = String(link?.label || '').toLowerCase()
  return label.includes('previous') || label.includes('laquo') || label.includes('anterior') || label.includes('«')
}

function isNext(link, idx) {
  if (link?.isNext) return true
  if (visibleLinks.value && idx === visibleLinks.value.length - 1) return true
  const label = String(link?.label || '').toLowerCase()
  return label.includes('next') || label.includes('raquo') || label.includes('siguiente') || label.includes('»')
}

const visibleLinks = computed(() => {
  const pag = props.pagination
  const links = pag?.links || []
  if (!links.length) return []

  // Si hay 3 o menos enlaces (por ej. sólo Prev, 1, Next) no hay que recortar nada
  if (links.length <= 3) return links

  let currentPage = Number(pag.current_page)
  let lastPage = Number(pag.last_page)

  // Si no vienen definidos explícitamente en el objeto, inferir desde los links
  if (!currentPage || isNaN(currentPage)) {
    const activeLink = links.find(l => l.active)
    currentPage = activeLink ? parseInt(activeLink.label, 10) : 1
  }
  if (!lastPage || isNaN(lastPage)) {
    let max = 1
    for (const l of links) {
      const n = parseInt(l.label, 10)
      if (!isNaN(n) && n > max) max = n
    }
    lastPage = max
  }

  const side = Math.max(0, Number(props.onEachSide) || 0)

  // Si el total de páginas cabe sin recortar, retornamos los links completos
  if (lastPage <= (side * 2 + 4)) {
    return links
  }

  const prevLink = { ...links[0], isPrev: true }
  const nextLink = { ...links[links.length - 1], isNext: true }

  const sampleUrl = links.find(l => l.url)?.url

  function makePageLink(pageNum) {
    const existing = links.find(l => String(l.label) === String(pageNum))
    if (existing) {
      return {
        ...existing,
        active: pageNum === currentPage
      }
    }

    let url = null
    if (sampleUrl) {
      try {
        const u = new URL(sampleUrl, window.location.origin)
        u.searchParams.set('page', String(pageNum))
        url = u.toString()
      } catch {
        if (sampleUrl.includes('page=')) {
          url = sampleUrl.replace(/page=\d+/, `page=${pageNum}`)
        } else {
          const sep = sampleUrl.includes('?') ? '&' : '?'
          url = `${sampleUrl}${sep}page=${pageNum}`
        }
      }
    }

    return {
      url,
      label: String(pageNum),
      active: pageNum === currentPage
    }
  }

  const makeEllipsis = () => ({
    url: null,
    label: '...',
    active: false
  })

  // Rango alrededor de la página actual
  const start = Math.max(1, currentPage - side)
  const end = Math.min(lastPage, currentPage + side)

  const pageNumbers = []
  for (let i = start; i <= end; i++) {
    pageNumbers.push(i)
  }

  const result = [prevLink]

  // Primera página y puntos suspensivos izquierdos
  if (pageNumbers[0] > 1) {
    result.push(makePageLink(1))
    if (pageNumbers[0] === 3) {
      result.push(makePageLink(2))
    } else if (pageNumbers[0] > 3) {
      result.push(makeEllipsis())
    }
  }

  // Páginas visibles centrales
  for (const p of pageNumbers) {
    result.push(makePageLink(p))
  }

  // Puntos suspensivos derechos y última página
  const lastShown = pageNumbers[pageNumbers.length - 1]
  if (lastShown < lastPage) {
    if (lastPage - lastShown === 2) {
      result.push(makePageLink(lastPage - 1))
    } else if (lastPage - lastShown > 2) {
      result.push(makeEllipsis())
    }
    result.push(makePageLink(lastPage))
  }

  result.push(nextLink)
  return result
})
</script>

<template>
  <div class="flex flex-col sm:flex-row items-center justify-between gap-4 p-4 border-t bg-white text-sm text-gray-700 select-none">
    
    <!-- Izquierda: Selector 10/20/50/100 y totalizador -->
    <div class="flex flex-wrap items-center gap-4">
      <div class="flex items-center gap-2 text-xs text-gray-600 whitespace-nowrap">
        <label for="server-pagination-per-page" class="font-medium">Mostrar:</label>
        <select
          id="server-pagination-per-page"
          :value="currentPerPage"
          @change="onPerPageChange"
          class="min-w-[5.5rem] rounded border border-gray-300 bg-white py-1.5 pl-3 pr-8 text-xs font-semibold text-gray-700 shadow-sm focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary cursor-pointer"
        >
          <option
            v-for="opt in availablePerPageOptions"
            :key="opt"
            :value="opt"
          >
            {{ opt }}
          </option>
        </select>
        <span>registros por página</span>
      </div>

      <div class="text-xs text-gray-500 border-l pl-4 border-gray-200">
        <template v-if="pagination?.total > 0">
          Mostrando <span class="font-semibold text-gray-800">{{ pagination.from }}</span> a
          <span class="font-semibold text-gray-800">{{ pagination.to }}</span> de
          <span class="font-semibold text-gray-900">{{ pagination.total }}</span> registros
        </template>
        <template v-else>
          <span>Sin registros encontrados</span>
        </template>
      </div>
    </div>

    <!-- Derecha: Botones numéricos de navegación -->
    <div
      v-if="visibleLinks.length > 3"
      class="flex items-center gap-1"
    >
      <template v-for="(link, idx) in visibleLinks" :key="idx">
        <button
          type="button"
          :disabled="!link.url || link.active"
          @click="onPageClick(link.url)"
          class="inline-flex items-center justify-center min-w-[32px] h-8 px-2.5 text-xs rounded border transition-colors shadow-sm"
          :class="[
            link.active
              ? 'bg-primary text-white border-primary font-bold shadow-blue-100 cursor-default'
              : !link.url
                ? (link.label === '...' ? 'bg-transparent text-gray-400 border-transparent cursor-default select-none shadow-none' : 'bg-gray-50 text-gray-300 border-gray-200 cursor-not-allowed')
                : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50 hover:text-primary cursor-pointer'
          ]"
          :aria-label="isPrev(link, idx) ? 'Página anterior' : isNext(link, idx) ? 'Página siguiente' : link.label === '...' ? 'Más páginas' : `Página ${link.label}`"
        >
          <FontAwesomeIcon
            v-if="isPrev(link, idx)"
            :icon="faChevronLeft"
            class="text-xs"
          />
          <FontAwesomeIcon
            v-else-if="isNext(link, idx)"
            :icon="faChevronRight"
            class="text-xs"
          />
          <span v-else v-html="link.label"></span>
        </button>
      </template>
    </div>

  </div>
</template>
