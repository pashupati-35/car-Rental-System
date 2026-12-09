<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import FrontendLayout from '@/layouts/FrontendLayout.vue'
import axios from 'axios'

const props = defineProps<{
  booking: {
    id: number
    status: string
    total_price: number
    created_at: string | null
    car?: { car_name: string; car_model: string }
  }
  demoCheckout: boolean
}>()

const isSubmitting = ref(false)
const errorMessage = ref('')
const isOpen = computed(() => ['pending', 'reserved'].includes(props.booking.status)
  && Boolean(props.booking.created_at)
  && Date.now() - Date.parse(props.booking.created_at ?? '') < 7_200_000)

const handlePayment = async () => {
  if (isSubmitting.value) return
  errorMessage.value = ''
  isSubmitting.value = true
  try {
    const response = await axios.post('/payment/process', { booking_id: props.booking.id })
    router.visit(response.data.redirect_url)
  } catch (error) {
    errorMessage.value = axios.isAxiosError(error)
      ? error.response?.data?.message ?? 'Demo checkout could not be completed.'
      : 'Demo checkout could not be completed.'
  } finally {
    isSubmitting.value = false
  }
}
</script>

<template>
  <FrontendLayout>
    <Head title="Reservation" />
    <section class="mx-auto my-12 max-w-xl space-y-5 rounded-2xl border border-gray-200 bg-white p-6 dark:border-gray-800 dark:bg-gray-900">
      <h1 class="text-2xl font-bold">Reservation #{{ booking.id }}</h1>
      <p>{{ booking.car?.car_name }} {{ booking.car?.car_model }}</p>
      <p>Rental total <strong>${{ Number(booking.total_price).toFixed(2) }}</strong></p>
      <p v-if="isOpen && demoCheckout">Demo checkout confirms a test reservation without charging you.</p>
      <p v-else-if="isOpen">Your reservation is held for two hours. Contact the rental team to arrange payment.</p>
      <p v-else>Booking status: {{ booking.status }}</p>
      <p v-if="errorMessage" role="alert" class="text-sm text-red-600">{{ errorMessage }}</p>
      <div class="flex flex-wrap items-center gap-4">
        <button v-if="isOpen && demoCheckout" type="button" :disabled="isSubmitting"
          class="rounded-lg bg-blue-600 px-4 py-2 font-semibold text-white disabled:opacity-50" @click="handlePayment">
          {{ isSubmitting ? 'Confirming…' : 'Complete demo checkout' }}
        </button>
        <Link href="/customer/bookings" class="font-semibold text-blue-700 underline dark:text-blue-300">My bookings</Link>
      </div>
    </section>
  </FrontendLayout>
</template>
