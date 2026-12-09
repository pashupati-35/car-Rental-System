<script setup lang="ts">
import { ref, computed, watch } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import FrontendLayout from '@/layouts/FrontendLayout.vue'
import AppDatePicker from '@/components/AppDatePicker.vue'
import MessageBox from '@/components/MessageBox.vue'
import BookingLocationMap from '@/components/BookingLocationMap.vue'
import axios from 'axios'

const props = defineProps<{
  car: any
  disabledDates?: string[]
}>()

const page = usePage()

const isLoggedIn = computed(() => Boolean((page.props.auth as { customer?: unknown }).customer))
const carData = computed(() => props.car)
const disabledDatesList = computed(() => props.disabledDates ?? [])

// Booking form
const pickupLocation = ref('Kathmandu Central Hub')
const dropLocation = ref('Tribhuvan International Airport (TIA)')
const pickupDate = ref('')
const returnDate = ref('')
const rentalPurpose = ref('Vacation / Personal Trip')

// Interactive Map & Distance State
const showMapModal = ref(false)
const mapActiveTarget = ref<'pickup' | 'drop'>('pickup')
const mapDistanceKm = ref(0)

const openMapModal = (target: 'pickup' | 'drop' = 'pickup') => {
  mapActiveTarget.value = target
  showMapModal.value = true
}

const onMapPickupUpdate = (loc: { lat: number; lng: number; address: string }) => {
  pickupLocation.value = loc.address
}

const onMapDropUpdate = (loc: { lat: number; lng: number; address: string }) => {
  dropLocation.value = loc.address
}

const onMapDistanceUpdate = (distance: number) => {
  mapDistanceKm.value = distance
}

const onMapApply = (data: { pickup: { address: string }; drop: { address: string }; distanceKm: number }) => {
  pickupLocation.value = data.pickup.address
  dropLocation.value = data.drop.address
  mapDistanceKm.value = data.distanceKm
}

interface RentalQuote {
  available: boolean
  days: number
  total_price: number
  message: string
}

const checkingAvailability = ref(false)
const availabilityResult = ref<RentalQuote | null>(null)
const availabilityError = ref('')
const showLoginPromptModal = ref(false)
const submitting = ref(false)
const finalCalculatedPrice = computed(() => availabilityResult.value?.total_price ?? Number(carData.value.car_price_per_day))

watch([pickupDate, returnDate], async ([start, end], _previous, onCleanup) => {
  availabilityResult.value = null
  availabilityError.value = ''
  checkingAvailability.value = false
  if (!start || !end) return

  const controller = new AbortController()
  onCleanup(() => controller.abort())
  checkingAvailability.value = true

  try {
    const response = await axios.post<RentalQuote>('/api/bookings/check-availability', {
      car_id: carData.value.id,
      pick_up_date: start,
      last_date: end,
    }, { signal: controller.signal })
    if (controller.signal.aborted) return
    availabilityResult.value = response.data
    if (!response.data.available) availabilityError.value = response.data.message
  } catch (error) {
    if (!controller.signal.aborted) {
      availabilityError.value = axios.isAxiosError(error)
        ? error.response?.data?.message ?? 'Could not check availability.'
        : 'Could not check availability.'
    }
  } finally {
    if (!controller.signal.aborted) checkingAvailability.value = false
  }
}, { flush: 'sync' })

const reserve = async () => {
  if (!isLoggedIn.value) {
    showLoginPromptModal.value = true
    return
  }
  if (!availabilityResult.value?.available || submitting.value) return

  submitting.value = true
  try {
    const response = await axios.post('/api/bookings/create', {
      car_id: carData.value.id,
      pickup_location: pickupLocation.value,
      drop_location: dropLocation.value,
      pick_up_date: pickupDate.value,
      last_date: returnDate.value,
      purpose: rentalPurpose.value,
    })
    router.visit(response.data.redirect_url)
  } catch (error) {
    availabilityError.value = axios.isAxiosError(error)
      ? error.response?.data?.message ?? 'Could not reserve this vehicle.'
      : 'Could not reserve this vehicle.'
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <FrontendLayout>
    <Head :title="`${carData.car_name || ''} ${carData.car_model || ''} - Booking & Details`" />

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 space-y-8">
      <!-- Breadcrumb -->
      <nav class="flex items-center gap-2 text-xs text-gray-500">
        <Link
          href="/"
          class="hover:text-blue-600"
        >
          Home
        </Link>
        <span>/</span>
        <Link
          href="/cars"
          class="hover:text-blue-600"
        >
          Vehicles
        </Link>
        <span>/</span>
        <span class="text-gray-900 dark:text-white font-medium">{{ carData.car_name }} {{ carData.car_model }}</span>
      </nav>

      <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 items-start">
        <!-- Main Car, Owner & Driver Details (Left 2 cols) -->
        <div class="lg:col-span-2 space-y-6">
          <!-- Hero Car Image & Specs -->
          <div class="bg-white dark:bg-gray-900 rounded-3xl border border-gray-100 dark:border-gray-800 shadow-sm overflow-hidden">
            <div class="relative h-80 sm:h-96 bg-slate-100 dark:bg-gray-800">
              <img
                :src="carData.car_photo ? '/' + carData.car_photo : 'https://images.unsplash.com/photo-1549399542-7e3f8b79c341?w=1000&auto=format&fit=crop&q=80'"
                class="w-full h-full object-cover"
                :alt="carData.car_name"
              >
              <div class="absolute top-4 left-4 flex gap-2">
                <span class="px-3 py-1 rounded-full text-xs font-bold uppercase bg-emerald-500 text-white shadow-md">
                  {{ carData.available === 'yes' || carData.available === true ? 'Available' : 'Verified' }}
                </span>
                <span class="px-3 py-1 rounded-full text-xs font-bold uppercase bg-blue-600 text-white shadow-md">
                  Approved Fleet
                </span>
              </div>
            </div>

            <div class="p-6 sm:p-8 space-y-6">
              <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                  <h1 class="text-3xl sm:text-4xl font-black text-gray-900 dark:text-white">
                    {{ carData.car_name }} {{ carData.car_model }}
                  </h1>
                  <p class="text-sm text-gray-500 font-mono mt-1">
                    Registration No: <span class="font-bold text-gray-700 dark:text-gray-300">{{ carData.car_number }}</span>
                  </p>
                </div>
                <div class="text-left sm:text-right p-4 rounded-2xl bg-blue-50 dark:bg-blue-950/40 border border-blue-100 dark:border-blue-900/40">
                  <span class="text-3xl font-black text-blue-600 dark:text-blue-400">${{ carData.car_price_per_day }}</span>
                  <span class="text-xs text-gray-500 block">per rental day</span>
                </div>
              </div>

              <!-- Key Specs Grid -->
              <div>
                <h3 class="text-xs font-bold uppercase tracking-wider text-gray-400 mb-3">
                  Vehicle Specifications
                </h3>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                  <div class="p-4 rounded-2xl bg-gray-50 dark:bg-gray-800/60 border border-gray-100 dark:border-gray-800">
                    <span class="text-xs text-gray-500 block">Seating Capacity</span>
                    <span class="text-base font-bold text-gray-900 dark:text-white">{{ carData.number_of_seats }} Passengers</span>
                  </div>
                  <div class="p-4 rounded-2xl bg-gray-50 dark:bg-gray-800/60 border border-gray-100 dark:border-gray-800">
                    <span class="text-xs text-gray-500 block">Rate / Day</span>
                    <span class="text-base font-bold text-gray-900 dark:text-white">${{ carData.car_price_per_day }}</span>
                  </div>
                  <div class="p-4 rounded-2xl bg-gray-50 dark:bg-gray-800/60 border border-gray-100 dark:border-gray-800">
                    <span class="text-xs text-gray-500 block">Verification Status</span>
                    <span class="text-base font-bold text-emerald-600 capitalize">{{ carData.status }}</span>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- Owner Details Card -->
          <div class="p-6 sm:p-8 rounded-3xl bg-white dark:bg-gray-900 border border-gray-100 dark:border-gray-800 shadow-sm space-y-4">
            <div class="flex items-center justify-between">
              <div class="flex items-center gap-3">
                <div class="w-12 h-12 rounded-2xl bg-emerald-100 dark:bg-emerald-950 text-emerald-600 dark:text-emerald-400 flex items-center justify-center font-black text-lg">
                  {{ (carData.owner?.full_name || 'O')[0] }}
                </div>
                <div>
                  <h3 class="font-bold text-lg text-gray-900 dark:text-white">
                    {{ carData.owner?.full_name || 'Verified Fleet Owner' }}
                  </h3>
                  <p class="text-xs text-gray-500">
                    Registered Car Fleet Partner
                  </p>
                </div>
              </div>
              <span class="px-3 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-950 dark:text-emerald-400 dark:border-emerald-800">
                Verified Owner
              </span>
            </div>

          </div>

          <!-- Driver Details Card (from drivers table) -->
          <div class="p-6 sm:p-8 rounded-3xl bg-white dark:bg-gray-900 border border-gray-100 dark:border-gray-800 shadow-sm space-y-4">
            <div class="flex items-center justify-between">
              <div class="flex items-center gap-3">
                <div class="w-12 h-12 rounded-2xl bg-blue-100 dark:bg-blue-950 text-blue-600 dark:text-blue-400 flex items-center justify-center font-black text-lg overflow-hidden">
                  <img
                    v-if="carData.driver?.photo || carData.driver_photo"
                    :src="'/' + (carData.driver?.photo || carData.driver_photo)"
                    class="w-full h-full object-cover"
                  >
                  <span v-else>{{ (carData.driver?.name || carData.driver_name || 'D')[0] }}</span>
                </div>
                <div>
                  <h3 class="font-bold text-lg text-gray-900 dark:text-white">
                    Driver: {{ carData.driver?.name || carData.driver_name || 'Dedicated Fleet Driver' }}
                  </h3>
                  <p class="text-xs text-gray-500">
                    Professional Licensed Chauffeur &bull; {{ carData.driver?.experience_years || carData.driving_experience || '3+' }} Years Experience
                  </p>
                </div>
              </div>
              <span class="px-3 py-1 rounded-full text-xs font-semibold bg-blue-50 text-blue-700 border border-blue-200 dark:bg-blue-950 dark:text-blue-400 dark:border-blue-800">
                Active & Certified
              </span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-2 text-xs">
              <div class="p-3 rounded-xl bg-gray-50 dark:bg-gray-800/60">
                <span class="text-gray-400 block mb-0.5">Driver Status</span>
                <span class="font-semibold text-emerald-600 capitalize">{{ carData.driver?.status || 'Active' }}</span>
              </div>
            </div>
          </div>
        </div>

        <!-- Sticky Reservation & Calendar Box (Right col) -->
        <div class="space-y-6 sticky top-24">
          <div class="p-6 sm:p-8 rounded-3xl bg-white dark:bg-gray-900 border border-gray-100 dark:border-gray-800 shadow-xl space-y-6">
            <div class="flex items-center justify-between pb-3 border-b border-gray-100 dark:border-gray-800">
              <div>
                <h3 class="font-bold text-xl text-gray-900 dark:text-white">
                  Reserve Car & Schedule
                </h3>
                <p class="text-xs text-gray-500 mt-0.5">
                  Overlap Protection: Real-time calendar conflict check
                </p>
              </div>

              <!-- Map Popup Trigger Button -->
              <button
                type="button"
                class="px-3 py-1.5 rounded-xl border border-blue-200 dark:border-blue-800 bg-blue-50 dark:bg-blue-950/60 text-blue-600 dark:text-blue-400 text-xs font-bold flex items-center gap-1.5 hover:bg-blue-100 dark:hover:bg-blue-900 transition-all cursor-pointer shadow-xs"
                @click="openMapModal('pickup')"
              >
                <i class="ri-road-map-line text-sm" />
                <span>{{ mapDistanceKm > 0 ? `${mapDistanceKm} km mapped` : 'Open Map' }}</span>
              </button>
            </div>

            <!-- Login Prompt Banner when Guest -->
            <div
              v-if="!isLoggedIn"
              class="p-4 rounded-2xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800/60 text-xs space-y-2.5"
            >
              <div class="flex items-center gap-2 font-bold text-amber-800 dark:text-amber-300">
                <i class="ri-information-fill text-base text-amber-600 dark:text-amber-400" />
                <span>Login Required to Book</span>
              </div>
              <p class="text-amber-700 dark:text-amber-400 leading-relaxed">
                Please log in to your account before reserving this vehicle and completing payment.
              </p>
              <div class="flex items-center gap-2 pt-1">
                <Link
                  :href="`/customer/login?redirect=/cars/${carData.id}`"
                  class="px-3.5 py-1.5 rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 text-white font-bold text-xs shadow-xs transition-all flex items-center gap-1 cursor-pointer"
                >
                  <i class="ri-login-box-line text-xs" />
                  <span>Login / Sign In</span>
                </Link>
                <Link
                  href="/customer/register"
                  class="px-3.5 py-1.5 rounded-xl bg-white dark:bg-gray-900 border border-amber-300 dark:border-amber-700/80 text-amber-900 dark:text-amber-200 font-bold text-xs hover:bg-amber-100/50 transition-all cursor-pointer"
                >
                  Register
                </Link>
              </div>
            </div>

            <!-- Unavailable dates indicator -->
            <div
              v-if="disabledDatesList.length > 0"
              class="p-4 rounded-2xl bg-rose-50/70 dark:bg-rose-950/40 border border-rose-200/80 dark:border-rose-900/50 text-xs"
            >
              <div class="flex items-center justify-between mb-2">
                <span class="font-bold text-rose-800 dark:text-rose-300 flex items-center gap-1.5">
                  <span class="w-2 h-2 rounded-full bg-rose-500 animate-pulse" />
                  Reserved Dates (Unavailable)
                </span>
                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-rose-200/80 dark:bg-rose-900 text-rose-800 dark:text-rose-200">
                  {{ disabledDatesList.length }} Days
                </span>
              </div>
              <div class="flex flex-wrap gap-1.5 max-h-24 overflow-y-auto pe-1">
                <span
                  v-for="d in disabledDatesList"
                  :key="d"
                  class="px-2 py-1 rounded-lg bg-white dark:bg-rose-900/60 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300 text-[11px] font-mono font-semibold shadow-xs"
                >
                  {{ d }}
                </span>
              </div>
            </div>

            <form
              class="space-y-4"
              @submit.prevent="reserve"
            >
              <!-- Interactive Route Summary Banner -->
              <div
                class="p-3 rounded-2xl bg-gradient-to-r from-blue-50/90 to-indigo-50/90 dark:from-gray-800 dark:to-gray-800/80 border border-blue-100 dark:border-gray-700 flex items-center justify-between cursor-pointer hover:border-blue-300 dark:hover:border-gray-600 transition-all shadow-xs group"
                @click="openMapModal('pickup')"
              >
                <div class="flex items-center gap-2.5 min-w-0">
                  <div class="w-8 h-8 rounded-xl bg-blue-600 group-hover:bg-blue-700 text-white flex items-center justify-center text-sm shadow-xs shrink-0 transition-colors">
                    <i class="ri-route-line" />
                  </div>
                  <div class="min-w-0">
                    <div class="flex items-center gap-1.5">
                      <span class="text-xs font-bold text-gray-900 dark:text-white truncate">Route & Distance Map</span>
                      <span
                        v-if="mapDistanceKm > 0"
                        class="px-1.5 py-0.2 rounded-md bg-blue-600 text-white text-[10px] font-mono font-bold shrink-0"
                      >
                        {{ mapDistanceKm }} km
                      </span>
                    </div>
                    <p class="text-[11px] text-gray-500 dark:text-gray-400 truncate">
                      <span v-if="mapDistanceKm > 0">{{ pickupLocation }} &rarr; {{ dropLocation }}</span>
                      <span v-else>Click to search locations & calculate driving distance</span>
                    </p>
                  </div>
                </div>
                <div class="flex items-center gap-1 text-xs font-bold text-blue-600 dark:text-blue-400 shrink-0 ms-2">
                  <span>{{ mapDistanceKm > 0 ? 'Edit' : 'Select' }}</span>
                  <i class="ri-arrow-right-s-line" />
                </div>
              </div>

              <div>
                <label class="flex items-center gap-1.5 text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1.5">
                  <span class="w-2 h-2 rounded-full bg-emerald-500" />
                  <span>Pickup Location</span>
                </label>
                <div class="relative">
                  <input
                    v-model="pickupLocation"
                    type="text"
                    required
                    class="w-full ps-3.5 pe-24 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-xs text-gray-900 dark:text-white focus:ring-2 focus:ring-blue-500 focus:outline-none"
                  >
                  <button
                    type="button"
                    title="Click to search / pick on map"
                    class="absolute end-2 top-1.5 px-2 py-1 rounded-lg bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 dark:hover:bg-emerald-900 text-emerald-600 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800 text-[11px] font-bold flex items-center gap-1 cursor-pointer transition-all shadow-2xs"
                    @click="openMapModal('pickup')"
                  >
                    <i class="ri-map-pin-2-fill text-xs" />
                    <span>Pick on Map</span>
                  </button>
                </div>
              </div>

              <div>
                <label class="flex items-center gap-1.5 text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1.5">
                  <span class="w-2 h-2 rounded-full bg-indigo-500" />
                  <span>Drop-off Location</span>
                </label>
                <div class="relative">
                  <input
                    v-model="dropLocation"
                    type="text"
                    required
                    class="w-full ps-3.5 pe-24 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-xs text-gray-900 dark:text-white focus:ring-2 focus:ring-blue-500 focus:outline-none"
                  >
                  <button
                    type="button"
                    title="Click to search / drop on map"
                    class="absolute end-2 top-1.5 px-2 py-1 rounded-lg bg-indigo-50 dark:bg-indigo-950/60 hover:bg-indigo-100 dark:hover:bg-indigo-900 text-indigo-600 dark:text-indigo-400 border border-indigo-200 dark:border-indigo-800 text-[11px] font-bold flex items-center gap-1 cursor-pointer transition-all shadow-2xs"
                    @click="openMapModal('drop')"
                  >
                    <i class="ri-flag-2-fill text-xs" />
                    <span>Drop on Map</span>
                  </button>
                </div>
              </div>

              <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="min-w-0">
                  <AppDatePicker
                    v-model="pickupDate"
                    label="Pickup Date"
                    required
                    placeholder="Select pickup date"
                    min-date="today"
                    :disabled-dates="disabledDatesList"
                  />
                </div>
                <div class="min-w-0">
                  <AppDatePicker
                    v-model="returnDate"
                    label="Return Date"
                    required
                    placeholder="Select return date"
                    :min-date="pickupDate || 'today'"
                    :disabled-dates="disabledDatesList"
                  />
                </div>
              </div>

              <!-- Overlap Conflict Warning -->
              <MessageBox
                v-if="availabilityError"
                :message="availabilityError"
                type="error"
                @close="availabilityError = ''"
              />

              <!-- Dynamic Price Breakdown Card -->
              <div class="p-4 rounded-2xl bg-gradient-to-br from-blue-50/90 via-indigo-50/80 to-purple-50/70 dark:from-gray-800 dark:via-gray-800 dark:to-gray-800/90 border border-blue-100 dark:border-gray-700 space-y-2.5 text-xs">
                <div class="flex items-center justify-between font-bold text-gray-900 dark:text-white">
                  <span class="flex items-center gap-1.5">
                    <i class="ri-calculator-line text-blue-600" />
                    <span>Calculated Total Price</span>
                  </span>
                  <span class="text-base font-black text-blue-600 dark:text-blue-400">
                    ${{ finalCalculatedPrice.toFixed(2) }}
                  </span>
                </div>

                <p v-if="availabilityResult" class="text-gray-600 dark:text-gray-300">
                  {{ availabilityResult.days }} rental days at ${{ carData.car_price_per_day }} per day
                </p>
              </div>

              <!-- Booking Submit Button -->
              <button
                type="submit"
                :disabled="submitting || checkingAvailability || (isLoggedIn && !availabilityResult?.available)"
                class="w-full py-3.5 px-4 rounded-2xl bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 text-white font-bold text-sm shadow-xl shadow-blue-500/25 disabled:opacity-50 transition-all flex items-center justify-center gap-2 cursor-pointer"
              >
                <span v-if="checkingAvailability">Checking Calendar Overlaps...</span>
                <span
                  v-else-if="!isLoggedIn"
                  class="flex items-center gap-1.5"
                >
                  <i class="ri-login-box-line" />
                  <span>Sign in to reserve</span>
                </span>
                <span v-else>{{ submitting ? 'Reserving…' : 'Reserve vehicle' }}</span>
              </button>
            </form>
          </div>
        </div>
      </div>
    </div>

    <!-- Login Required Before Booking Modal -->
    <div
      v-if="showLoginPromptModal"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 backdrop-blur-sm p-4 overflow-y-auto"
    >
      <div class="bg-white dark:bg-gray-900 rounded-3xl border border-gray-100 dark:border-gray-800 shadow-2xl max-w-md w-full p-6 sm:p-8 space-y-6 relative animate-in fade-in zoom-in-95 duration-200">
        <button
          class="absolute top-5 right-5 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 text-xl font-bold cursor-pointer"
          @click="showLoginPromptModal = false"
        >
          &times;
        </button>

        <div class="text-center space-y-3">
          <div class="w-16 h-16 rounded-3xl bg-amber-50 dark:bg-amber-950/60 text-amber-600 dark:text-amber-400 flex items-center justify-center text-3xl mx-auto shadow-xs">
            <i class="ri-lock-line" />
          </div>

          <h3 class="text-2xl font-black text-gray-900 dark:text-white tracking-tight">
            Please Login Before Booking
          </h3>

          <p class="text-xs sm:text-sm text-gray-500 leading-relaxed max-w-xs mx-auto">
            You must be signed in to your customer account to reserve <strong>{{ carData.car_name }} {{ carData.car_model }}</strong>.
          </p>
        </div>

        <div class="p-4 rounded-2xl bg-gray-50 dark:bg-gray-800/60 border border-gray-100 dark:border-gray-800 text-xs space-y-2">
          <div class="flex items-center justify-between text-gray-600 dark:text-gray-300">
            <span>Selected Vehicle:</span>
            <span class="font-bold text-gray-900 dark:text-white">{{ carData.car_name }} {{ carData.car_model }}</span>
          </div>
          <div
            v-if="availabilityResult?.total_price"
            class="flex items-center justify-between text-gray-600 dark:text-gray-300"
          >
            <span>Total Estimate:</span>
            <span class="font-black text-blue-600 dark:text-blue-400 text-sm">${{ availabilityResult.total_price }}</span>
          </div>
        </div>

        <div class="flex flex-col gap-2.5 pt-2">
          <Link
            :href="`/customer/login?redirect=/cars/${carData.id}`"
            class="w-full py-3.5 px-4 rounded-2xl bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 text-white font-bold text-sm text-center shadow-lg shadow-blue-500/25 transition-all flex items-center justify-center gap-2 cursor-pointer"
          >
            <i class="ri-login-box-line" />
            <span>Sign In to Continue Booking</span>
          </Link>

          <Link
            href="/customer/register"
            class="w-full py-3 px-4 rounded-2xl bg-gray-100 hover:bg-gray-200 dark:bg-gray-800 dark:hover:bg-gray-700 text-gray-700 dark:text-gray-200 font-bold text-xs text-center transition-all cursor-pointer"
          >
            Don't have an account? Register
          </Link>

          <button
            type="button"
            class="w-full py-2 text-xs text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 transition-colors cursor-pointer"
            @click="showLoginPromptModal = false"
          >
            Cancel
          </button>
        </div>
      </div>
    </div>

    <!-- Interactive Map Modal Popup -->
    <BookingLocationMap
      v-model:is-open="showMapModal"
      :active-target="mapActiveTarget"
      :initial-pickup="pickupLocation"
      :initial-drop="dropLocation"
      @update:pickup="onMapPickupUpdate"
      @update:drop="onMapDropUpdate"
      @update:distance="onMapDistanceUpdate"
      @apply="onMapApply"
    />
  </FrontendLayout>
</template>
