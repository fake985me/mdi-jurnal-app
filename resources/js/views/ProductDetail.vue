<template>
  <section class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 pb-12">
    <!-- Tombol Back -->
    <div
      class="sticky top-14 md:top-16 z-20 -mx-4 sm:-mx-6 lg:-mx-8 px-4 sm:px-6 lg:px-8 py-3 flex flex-wrap items-center justify-between gap-3 border-b border-slate-300 bg-linear-to-r from-slate-200 to-slate-300">
      <button @click="goBack"
        class="text-sm sm:text-base font-medium text-sky-800 tracking-tight hover:underline">
        {{ $t('ui.back') }}
      </button>
      <h2 class="text-lg sm:text-2xl font-bold tracking-tight text-gray-900">
        {{ $t('ui.productDetail') }}
      </h2>
    </div>
    <component :is="detailComponent" v-if="detailComponent && product" :product="product" :category="route.query.category" :sub="route.query.sub" />
    <!-- Related Products -->
    <section class="mt-16 w-full max-w-7xl px-4" v-if="relatedProducts.length">
      <h2 class="text-2xl font-bold mb-6 text-gray-900 text-center">{{ $t('ui.relatedProducts') }}</h2>
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
        <div v-for="product in relatedProducts" :key="product.id"
          class="w-full bg-white border border-slate-900 shadow-md rounded-xl hover:scale-105 duration-300 hover:shadow-xl">
          <RouterLink :to="{
            name: 'product-detail',
            params: { slug: product.slug },
            query: {
              category: route.query.category || product.category,
              sub: route.query.sub || product.subCategory
            }
          }">
            <img :src="product.image" :alt="product.title" class="w-full h-44 object-contain rounded-t-lg p-4" />
          </RouterLink>
          <div class="px-4 py-3 text-center">
            <h3 class="text-md font-semibold text-gray-900 truncate">
              <RouterLink :to="{
                name: 'product-detail',
                params: { slug: product.slug },
                query: {
                  category: route.query.category || product.category,
                  sub: route.query.sub || product.subCategory
                }
              }" class="hover:underline">
                {{ product.title }}
              </RouterLink>
            </h3>
            <p class="text-sm text-gray-500" v-if="product.spec1">{{ product.spec1 }}</p>
            <p class="text-sm text-gray-500" v-if="product.spec2">{{ product.spec2 }}</p>
          </div>
        </div>
      </div>
    </section>
    <div v-else class="p-8 text-center text-gray-500">
      {{ $t('ui.productNotFoundOrTypeNotRecognized') }}
    </div>
  </section>
</template>

<script setup>
import { computed, watchEffect, defineAsyncComponent } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import useProducts from '../composable/useProducts'


const route = useRoute()
const router = useRouter()
const slug = computed(() => route.params.slug)

// Call useProducts as a function to get the reactive products ref
const { products } = useProducts()

watchEffect(() => {
  // No need to set product.value here, handled by computed below
})
const product = computed(() => {
  const list = Array.isArray(products?.value) ? products.value : []
  return list.find(p => p.slug === slug.value) ||
    list.find(p => String(p.id) === String(slug.value)) ||
    null
})

console.log('product di detail:', product.value) // <-- taruh di sini

const relatedProducts = computed(() => {
  if (!product.value) return []
  const currentCat = (route.query.category || '').toLowerCase().trim()
  return products.value.filter((p) => {
    if (p.slug === product.value.slug || String(p.id) === String(product.value.id)) return false
    if (currentCat) {
      const pCats = p.categories?.map(c => c.toLowerCase()) || []
      const inPairs = p.category_pairs?.some(cp => cp.category_name?.toLowerCase() === currentCat)
      return pCats.includes(currentCat) || inPairs || p.category?.toLowerCase().includes(currentCat)
    }
    return p.category === product.value.category
  })
})

const features = computed(() => {
  if (!product.value) return []
  return Array.from({ length: 15 }, (_, i) => product.value[`fitur${i + 1}`]).filter(
    (f) => f && f !== 'null'
  )
})

const detailComponent = computed(() => {
  if (!product.value) return null
  // Use the unified ProductDetail component for all products
  return defineAsyncComponent(() => import('./Product/ProductDetail.vue'))
})

const goBack = () => {
  const category = route.query.category
  const subCategory = route.query.sub

  router.push({
    name: 'Product',
    query: {
      ...(category ? { category } : {}),
      ...(subCategory ? { sub: subCategory } : {}),
    },
  })
}
</script>
