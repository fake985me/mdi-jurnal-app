<template>
  <div id="hero" class="bg-white text-white py-10 relative">
    <Transition name="fade" mode="out-in">
      <div :key="currentIndex" class="absolute inset-0">
        <component v-if="slides[currentIndex].component" :is="slides[currentIndex].component"
          class="absolute inset-0 w-full h-full bg-white object-cover z-0" />
        <div v-else class="absolute inset-0 bg-cover bg-center z-0"
          :style="{ backgroundImage: `url(${slides[currentIndex].bg})` }"></div>

        <div class="bg-slate-300/20 absolute inset-0 z-0"></div>

        <!-- Konten -->
        <div class="relative z-10 h-full flex flex-col justify-center items-center text-center px-12 sm:px-16 py-6">
          <div
            v-if="slides[currentIndex].imgLeft || slides[currentIndex].midLeft || slides[currentIndex].midRight || slides[currentIndex].imgRight"
            class="grid grid-cols-2 md:flex items-center justify-center gap-3 sm:gap-6 w-full max-w-5xl mx-auto">
            <img v-if="slides[currentIndex].imgLeft" :src="slides[currentIndex].imgLeft"
              class="w-28 sm:w-40 md:w-52 max-w-[200px] mx-auto h-auto animate-fadeInLeft" />
            <img v-if="slides[currentIndex].midLeft" :src="slides[currentIndex].midLeft"
              class="w-24 sm:w-32 md:w-36 max-w-[140px] mx-auto h-auto animate-fadeInLeft" />
            <img v-if="slides[currentIndex].midRight" :src="slides[currentIndex].midRight"
              class="w-28 sm:w-36 md:w-40 max-w-[160px] mx-auto h-auto animate-fadeInRight" />
            <img v-if="slides[currentIndex].imgRight" :src="slides[currentIndex].imgRight"
              class="w-28 sm:w-40 md:w-44 max-w-[180px] mx-auto h-auto animate-fadeInRight" />
          </div>

          <div v-if="slides[currentIndex].centerImg" class="mb-3 sm:mb-4 w-full flex justify-center">
            <img :src="slides[currentIndex].centerImg" class="w-64 sm:w-96 md:w-[560px] max-w-[80vw] h-auto mx-auto animate-fadeInDown object-contain" />
          </div>

          <p
            class="text-base sm:text-xl md:text-2xl mt-3 sm:mt-4 animate-fadeInUp max-w-2xl mx-auto drop-shadow-[0_2px_3px_rgba(101,101,223,0.8)] text-shadow-xl text-shadow-sky-300">
            {{ slides[currentIndex].text }}
          </p>
        </div>
      </div>
    </Transition>


    <!-- Navigasi -->
    <button @click="prevSlide"
      class="absolute top-1/2 left-4 transform -translate-y-1/2 bg-gray-800/50 hover:bg-gray-700/80 text-white p-3 rounded-full z-20">
      ❮
    </button>
    <button @click="nextSlide"
      class="absolute top-1/2 right-4 transform -translate-y-1/2 bg-gray-800/50 hover:bg-gray-700/80 text-white p-3 rounded-full z-20">
      ❯
    </button>

    <!-- Dots -->
    <div class="absolute bottom-6 flex gap-2 justify-center w-full z-20">
      <button v-for="(slide, index) in slides" :key="index"
        class="w-2 h-2 rounded-full bg-gray-300 transition-all duration-300"
        :class="{ 'bg-blue-500 scale-125': index === currentIndex }" @click="goToSlide(index)"></button>
    </div>
  </div>
</template>

<script setup>
import { uiText } from '../utils/uiText';

import { ref, onMounted, onUnmounted, markRaw } from 'vue'
import LineAnimationSVG from '@/components/icons/LineAnimationSVG.vue'

// Use window.axios which has baseURL configured in bootstrap.js
const axios = window.axios

const currentIndex = ref(0)
let intervalId = null

// Default/fallback slides (in case API fails)
const defaultSlides = [
  {
    useComponent: true,
    component: markRaw(LineAnimationSVG),
    centerImg: '/assets/static/carousel/mdi.png',
    centerImgWidth: 500,
    centerImgHeight: 250,
    text: uiText("Distributor tepercaya dan dukungan teknis berpengalaman untuk perangkat DASAN di Indonesia"),
  },
  {
    bg: '/assets/static/carousel/2.jpg',
    centerImg: '/assets/static/carousel/dasan.png',
    centerImgWidth: 500,
    centerImgHeight: 250,
    text: uiText("Solusi konektivitas untuk jaringan Anda"),
  },
  {
    bg: '/assets/static/carousel/3.jpg',
    imgLeft: '/assets/static/carousel/hero_1.png',
    midLeft: '/assets/static/carousel/hero_2.png',
    midRight: '/assets/static/carousel/hero_3.png',
    imgRight: '/assets/static/carousel/hero_4.png',
    text: uiText("Solusi yang melampaui harapan Anda"),
  },
]

const slides = ref([...defaultSlides])

// Fetch slides from API
const fetchSlides = async () => {
  try {
    const response = await axios.get('/api/guest/carousel-slides')
    if (response.data && response.data.length > 0) {
      // Map API data to component format
      slides.value = response.data.map(slide => ({
        bg: slide.bg_image || undefined,
        centerImg: slide.center_img || undefined,
        imgLeft: slide.img_left || undefined,
        midLeft: slide.mid_left || undefined,
        midRight: slide.mid_right || undefined,
        imgRight: slide.img_right || undefined,
        text: slide.text,
        useComponent: slide.use_component,
        component: slide.use_component && slide.component_name === 'LineAnimationSVG' ? markRaw(LineAnimationSVG) : undefined,
      }))
    }
  } catch (error) {
    console.error('Failed to load carousel slides, using defaults:', error)
    // Use default slides on error
  }
}

const nextSlide = () => {
  currentIndex.value = (currentIndex.value + 1) % slides.value.length
}

const prevSlide = () => {
  currentIndex.value = (currentIndex.value - 1 + slides.value.length) % slides.value.length
}

const goToSlide = (index) => {
  currentIndex.value = index
}

const startAutoSlide = () => {
  if (intervalId) clearInterval(intervalId)
  intervalId = setInterval(nextSlide, 7500) // ganti interval ke 5 detik agar tidak terlalu cepat
}

onMounted(async () => {
  await fetchSlides()
  startAutoSlide()
})

onUnmounted(() => {
  if (intervalId) clearInterval(intervalId)
})
</script>

<style scoped>
#hero {
  min-height: 360px;
  height: clamp(380px, calc(100dvh - 4.5rem), 760px);
  background: #000;
  position: relative;
  overflow: hidden;
}

/* Animasi sederhana */
@keyframes fadeInLeft {
  from {
    opacity: 0;
    transform: translateX(-20px);
  }

  to {
    opacity: 1;
    transform: translateX(0);
  }
}

@keyframes fadeInRight {
  from {
    opacity: 0;
    transform: translateX(20px);
  }

  to {
    opacity: 1;
    transform: translateX(0);
  }
}

@keyframes fadeInUp {
  from {
    opacity: 0;
    transform: translateY(20px);
  }

  to {
    opacity: 1;
    transform: translateY(0);
  }
}

@keyframes fadeInDown {
  from {
    opacity: 0;
    transform: translateY(-20px);
  }

  to {
    opacity: 1;
    transform: translateY(0);
  }
}

.animate-fadeInLeft {
  animation: fadeInLeft 2s ease-in-out;
}

.animate-fadeInRight {
  animation: fadeInRight 2s ease-in-out;
}

.animate-fadeInUp {
  animation: fadeInUp 2s ease-in-out;
}

.animate-fadeInDown {
  animation: fadeInDown 2s ease-in-out;
}


.emboss {
  background: rgb(196, 196, 196);
  color: rgba(0, 0, 0, 0.6);
  text-shadow:
    2px 8px 6px rgba(0, 0, 0, 0.2),
    0px -5px 16px rgba(43, 42, 42, 0.3);
}
</style>
