<script setup lang="ts">
import { ref } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import AdminLayout from '@/layouts/AdminLayout.vue'
import axios from 'axios'
import type { CustomerItem, CustomerStats, CustomerBookingItem, CustomerPaymentItem } from './types'
import CustomerStatsOverview from './components/details/CustomerStatsOverview.vue'
import CustomerBookingsTab from './components/details/CustomerBookingsTab.vue'
import CustomerPaymentsTab from './components/details/CustomerPaymentsTab.vue'
import BookingFormModal from './components/details/BookingFormModal.vue'
import PaymentFormModal from './components/details/PaymentFormModal.vue'
import CustomerFormModal from './components/CustomerFormModal.vue'
import MessageBox from '@/components/MessageBox.vue'
import { resolveMediaUrl } from '@/utils/helpers'

const props = defineProps<{
  customer: CustomerItem
  bookings: CustomerBookingItem[]
  payments: CustomerPaymentItem[]
  availableCars: Array<any>
  stats: CustomerStats
}>()

const paymentBooking = Number(new URLSearchParams(usePage().url.split('?')[1] ?? '').get('payment_booking'))
const activeTab = ref<'bookings' | 'payments' | 'profile'>(paymentBooking ? 'payments' : 'bookings')
const message = ref('')
const errorMessage = ref('')
const submitting = ref(false)
const loggingIn = ref(false)

const loginAsCustomer = async () => {
  if (!props.customer) return
  if (!confirm(`Are you sure you want to log in as customer "${props.customer.name || props.customer.full_name || props.customer.email}"? You will be redirected to the customer portal dashboard.`)) return

  try {
    loggingIn.value = true

    const res = await axios.post(`/admin/customers/${props.customer.id}/login-as`)
    if (res.data?.redirect_url) {
      window.location.href = res.data.redirect_url
    } else {
      window.location.href = '/customer/dashboard'
    }
  } catch (err: any) {
    alert(err?.response?.data?.message || 'Failed to authenticate as customer.')
    loggingIn.value = false
  }
}

// Edit Profile Modal
const showEditProfileModal = ref(false)

const profileForm = ref<Partial<CustomerItem>>({
  name: props.customer.name || props.customer.full_name || '',
  email: props.customer.email,
  phone_number: props.customer.phone_number || props.customer.phone || '',
  address: props.customer.address || '',
  gender: props.customer.gender || 'male',
})

const resolveCustomerImage = (c: CustomerItem) => {
  if (!c) return ''
  
  return resolveMediaUrl(c.image || c.photo, c.image_path, 'customer')
}

const openEditProfile = () => {
  profileForm.value = {
    name: props.customer.name || props.customer.full_name || '',
    email: props.customer.email,
    phone_number: props.customer.phone_number || props.customer.phone || '',
    address: props.customer.address || '',
    gender: props.customer.gender || 'male',
  }
  errorMessage.value = ''
  showEditProfileModal.value = true
}

const saveCustomerProfile = async (formData: FormData) => {
  submitting.value = true
  errorMessage.value = ''
  try {
    const res = await axios.post(`/admin/customers/${props.customer.id}`, formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    })

    if (res.data?.status === 'success' || res.status === 200) {
      message.value = 'Customer profile updated successfully.'
      showEditProfileModal.value = false
      router.reload({ only: ['customer'] })
    }
  } catch (err: any) {
    errorMessage.value = err.response?.data?.message || 'Failed to update profile.'
  } finally {
    submitting.value = false
  }
}

// Booking Modal State
const showBookingModal = ref(false)
const isEditingBooking = ref(false)

const bookingForm = ref<Partial<CustomerBookingItem>>({
  id: 0,
  car_id: props.availableCars[0]?.id || 0,
  pick_up_date: new Date().toISOString().split('T')[0],
  last_date: new Date(Date.now() + 86400000 * 3).toISOString().split('T')[0],
  pickup_location: 'Central Airport Hub',
  drop_location: 'Central Airport Hub',
  total_price: props.availableCars[0]?.price_per_day || 150,
  status: 'confirm',
  purpose: 'Personal Travel',
})

const openAddBookingModal = () => {
  isEditingBooking.value = false
  bookingForm.value = {
    id: 0,
    car_id: props.availableCars[0]?.id || 0,
    pick_up_date: new Date().toISOString().split('T')[0],
    last_date: new Date(Date.now() + 86400000 * 3).toISOString().split('T')[0],
    pickup_location: 'Central Airport Hub',
    drop_location: 'Central Airport Hub',
    total_price: props.availableCars[0]?.price_per_day || 150,
    status: 'confirm',
    purpose: 'Personal Travel',
  }
  errorMessage.value = ''
  showBookingModal.value = true
}

const openEditBookingModal = (b: CustomerBookingItem) => {
  isEditingBooking.value = true
  bookingForm.value = {
    id: b.id,
    car_id: b.car_id,
    pick_up_date: b.pick_up_date ? b.pick_up_date.split('T')[0] : '',
    last_date: b.last_date ? b.last_date.split('T')[0] : '',
    pickup_location: b.pickup_location,
    drop_location: b.drop_location,
    total_price: b.total_price,
    status: b.status,
    purpose: b.purpose || '',
  }
  errorMessage.value = ''
  showBookingModal.value = true
}

const saveBooking = async () => {
  submitting.value = true
  errorMessage.value = ''
  try {
    if (isEditingBooking.value && bookingForm.value.id) {
      const res = await axios.post(`/admin/customers/${props.customer.id}/bookings/${bookingForm.value.id}`, bookingForm.value)
      if (res.data?.status === 'success' || res.status === 200) {
        message.value = 'Booking record updated.'
        showBookingModal.value = false
        router.reload({ only: ['bookings', 'stats'] })
      }
    } else {
      const res = await axios.post(`/admin/customers/${props.customer.id}/bookings`, bookingForm.value)
      if (res.data?.status === 'success' || res.status === 200 || res.status === 201) {
        message.value = 'Vehicle booked successfully for customer.'
        showBookingModal.value = false
        router.reload({ only: ['bookings', 'stats'] })
      }
    }
  } catch (err: any) {
    errorMessage.value = err.response?.data?.message || 'Failed to save booking.'
  } finally {
    submitting.value = false
  }
}

const deleteBooking = async (bookingId: number) => {
  if (!confirm('Are you sure you want to delete this booking order?')) return
  try {
    const res = await axios.delete(`/admin/customers/${props.customer.id}/bookings/${bookingId}`)
    if (res.data?.status === 'success' || res.status === 200) {
      message.value = 'Booking deleted.'
      router.reload({ only: ['bookings', 'stats'] })
    }
  } catch (err: any) {
    alert(err.response?.data?.message || 'Failed to delete booking.')
  }
}

// Payment Modal State
const showPaymentModal = ref(false)

const paymentForm = ref({
  booking_id: props.bookings[0]?.id || '',
  car_id: props.bookings[0]?.car_id || '',
  amount: '' as number | string,
  reference: '',
})

const openRecordPaymentModal = () => {
  const booking = props.bookings.find(item => item.id === paymentBooking) ?? props.bookings[0]
  paymentForm.value = {
    booking_id: booking?.id ?? '',
    car_id: booking?.car_id ?? '',
    amount: '',
    reference: '',
  }
  errorMessage.value = ''
  showPaymentModal.value = true
}

if (paymentBooking && props.bookings.some(booking => booking.id === paymentBooking)) {
  openRecordPaymentModal()
}

const savePayment = async () => {
  submitting.value = true
  errorMessage.value = ''
  try {
    const res = await axios.post(`/admin/customers/${props.customer.id}/payments`, paymentForm.value)
    if (res.data?.status === 'success' || res.status === 200 || res.status === 201) {
      message.value = 'Payment transaction recorded.'
      showPaymentModal.value = false
      router.reload({ only: ['payments', 'stats'] })
    }
  } catch (err: any) {
    errorMessage.value = err.response?.data?.message || 'Failed to record payment.'
  } finally {
    submitting.value = false
  }
}

const deletePayment = async (paymentId: number) => {
  if (!confirm('Void this payment entry? This does not issue a refund.')) return
  try {
    const res = await axios.delete(`/admin/customers/${props.customer.id}/payments/${paymentId}`)
    if (res.data?.status === 'success' || res.status === 200) {
      message.value = 'Payment entry voided.'
      router.reload({ only: ['payments', 'stats'] })
    }
  } catch (err: any) {
    alert(err.response?.data?.message || 'Failed to delete payment.')
  }
}
</script>

<template>
  <AdminLayout>
    <Head :title="`${customer.name || customer.full_name} - Customer Hub`" />

    <div class="space-y-6">
      <!-- Back Link & Title Header -->
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="space-y-1">
          <div class="flex items-center gap-2">
            <Link
              href="/admin/customers"
              class="text-xs font-bold text-slate-500 hover:text-indigo-600 flex items-center gap-1 transition-colors"
            >
              <i class="ri-arrow-left-line" />
              <span>Back to Customers</span>
            </Link>
            <span class="text-slate-300 dark:text-slate-700">&bull;</span>
            <span class="px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300 text-[10px] font-extrabold uppercase">
              Customer Hub
            </span>
          </div>

          <div class="flex items-center gap-3">
            <div class="w-12 h-12 rounded-2xl bg-indigo-600 text-white flex items-center justify-center font-black text-lg shadow-md shadow-indigo-500/20 overflow-hidden shrink-0">
              <img
                v-if="resolveCustomerImage(customer)"
                :src="resolveCustomerImage(customer)"
                :alt="customer.name || customer.full_name"
                class="w-full h-full object-cover"
                @error="(e) => (e.target as HTMLElement).style.display = 'none'"
              >
              <span>
                {{ (customer.name || customer.full_name || 'C').charAt(0).toUpperCase() }}
              </span>
            </div>
            <div>
              <h2 class="text-2xl font-black text-slate-900 dark:text-white tracking-tight flex items-center gap-2">
                {{ customer.name || customer.full_name }}
              </h2>
              <p class="text-xs text-slate-500 font-mono">
                {{ customer.email }} &bull; Customer ID #CUST-{{ customer.id }}
              </p>
            </div>
          </div>
        </div>

        <!-- Header Actions -->
        <div class="flex items-center gap-2">
          <Link
            :href="`/admin/crm/customers/${customer.id}/timeline`"
            class="px-3.5 py-2 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800/60 font-bold text-xs flex items-center gap-1.5 transition-colors"
            title="Customer 360 timeline & CRM touchpoints"
          >
            <i class="ri-shield-user-line text-indigo-600 dark:text-indigo-400 text-sm" />
            <span>CRM 360</span>
          </Link>
          <Link
            :href="`/admin/activity-logs?customer_id=${customer.id}&search=${encodeURIComponent(customer.name || customer.email || '')}`"
            class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-200 font-bold text-xs flex items-center gap-1.5 transition-colors"
            title="View customer activity logs"
          >
            <i class="ri-history-line" />
            <span>Activity Logs</span>
          </Link>
          <Link
            :href="`/admin/email-logs?customer_id=${customer.id}&to=${encodeURIComponent(customer.email || '')}`"
            class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-200 font-bold text-xs flex items-center gap-1.5 transition-colors"
            title="View customer email dispatch history"
          >
            <i class="ri-mail-check-line" />
            <span>Email Logs</span>
          </Link>
          <button
            type="button"
            :disabled="loggingIn"
            class="px-3.5 py-2 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/60 font-bold text-xs cursor-pointer flex items-center gap-1.5 transition-colors disabled:opacity-50"
            title="Log in to customer portal dashboard as this customer"
            @click="loginAsCustomer"
          >
            <i
              v-if="loggingIn"
              class="ri-loader-4-line animate-spin text-emerald-600"
            />
            <i
              v-else
              class="ri-login-box-line text-emerald-600"
            />
            <span>Login as Customer</span>
          </button>

          <button
            type="button"
            class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-200 font-bold text-xs cursor-pointer flex items-center gap-1.5"
            @click="openEditProfile"
          >
            <i class="ri-edit-line" />
            <span>Edit Profile</span>
          </button>
          <button
            type="button"
            class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs shadow-md shadow-indigo-500/20 cursor-pointer flex items-center gap-1.5"
            @click="openAddBookingModal"
          >
            <i class="ri-add-line" />
            <span>Book Car</span>
          </button>
        </div>
      </div>

      <!-- Flash Notification -->
      <MessageBox
        v-model="message"
        type="success"
      />
      <MessageBox
        v-model="errorMessage"
        type="error"
      />

      <!-- KPI Stats Overview -->
      <CustomerStatsOverview :stats="props.stats" />

      <!-- Tab Navigation -->
      <div class="flex items-center gap-2 border-b border-slate-200/80 dark:border-slate-800 pb-2">
        <button
          type="button"
          :class="activeTab === 'bookings' ? 'bg-indigo-600 text-white font-bold shadow-xs' : 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 border border-slate-200/80 dark:border-slate-800 hover:bg-slate-50'"
          class="px-4 py-2 rounded-xl text-xs flex items-center gap-2 transition-all cursor-pointer font-semibold"
          @click="activeTab = 'bookings'"
        >
          <i class="ri-calendar-check-line" />
          <span>Rental Bookings</span>
          <span
            class="px-1.5 py-0.2 rounded-full text-[10px] font-mono font-bold"
            :class="activeTab === 'bookings' ? 'bg-white/20' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400'"
          >
            {{ bookings.length }}
          </span>
        </button>

        <button
          type="button"
          :class="activeTab === 'payments' ? 'bg-indigo-600 text-white font-bold shadow-xs' : 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 border border-slate-200/80 dark:border-slate-800 hover:bg-slate-50'"
          class="px-4 py-2 rounded-xl text-xs flex items-center gap-2 transition-all cursor-pointer font-semibold"
          @click="activeTab = 'payments'"
        >
          <i class="ri-money-dollar-circle-line" />
          <span>Payment History</span>
          <span
            class="px-1.5 py-0.2 rounded-full text-[10px] font-mono font-bold"
            :class="activeTab === 'payments' ? 'bg-white/20' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400'"
          >
            {{ payments.length }}
          </span>
        </button>

        <button
          type="button"
          :class="activeTab === 'profile' ? 'bg-indigo-600 text-white font-bold shadow-xs' : 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 border border-slate-200/80 dark:border-slate-800 hover:bg-slate-50'"
          class="px-4 py-2 rounded-xl text-xs flex items-center gap-2 transition-all cursor-pointer font-semibold"
          @click="activeTab = 'profile'"
        >
          <i class="ri-user-line" />
          <span>Customer Details</span>
        </button>
      </div>

      <!-- Tab Contents -->
      <div>
        <!-- Bookings Tab -->
        <CustomerBookingsTab
          v-if="activeTab === 'bookings'"
          :bookings="bookings"
          @add-booking="openAddBookingModal"
          @edit-booking="openEditBookingModal"
          @delete-booking="deleteBooking"
        />

        <!-- Payments Tab -->
        <CustomerPaymentsTab
          v-else-if="activeTab === 'payments'"
          :payments="payments"
          @record-payment="openRecordPaymentModal"
          @delete-payment="deletePayment"
        />

        <!-- Profile Details Tab -->
        <div
          v-else-if="activeTab === 'profile'"
          class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200/80 dark:border-slate-800 shadow-xs p-6 space-y-6"
        >
          <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-4">
            <div>
              <h3 class="font-bold text-base text-slate-900 dark:text-white">
                Account Information & Address
              </h3>
              <p class="text-xs text-slate-500">
                Contact information, location, and account verification.
              </p>
            </div>
            <button
              type="button"
              class="px-3.5 py-1.5 rounded-xl bg-indigo-600 text-white font-bold text-xs cursor-pointer hover:bg-indigo-700"
              @click="openEditProfile"
            >
              Edit Details
            </button>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4 text-xs">
            <div class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-800/50 space-y-1">
              <span class="text-[10px] uppercase font-bold text-slate-400">Full Name</span>
              <p class="font-bold text-sm text-slate-900 dark:text-white">
                {{ customer.name || customer.full_name }}
              </p>
            </div>
            <div class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-800/50 space-y-1">
              <span class="text-[10px] uppercase font-bold text-slate-400">Email Address</span>
              <p class="font-semibold text-slate-800 dark:text-slate-200 font-mono">
                {{ customer.email }}
              </p>
            </div>
            <div class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-800/50 space-y-1">
              <span class="text-[10px] uppercase font-bold text-slate-400">Phone Contact</span>
              <p class="font-semibold text-slate-800 dark:text-slate-200">
                {{ customer.phone_number || customer.phone || customer.mobile || 'N/A' }}
              </p>
            </div>
            <div class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-800/50 space-y-1">
              <span class="text-[10px] uppercase font-bold text-slate-400">Gender</span>
              <p class="capitalize font-semibold text-slate-800 dark:text-slate-200">
                {{ customer.gender || 'Not specified' }}
              </p>
            </div>
            <div class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-800/50 space-y-1 sm:col-span-2">
              <span class="text-[10px] uppercase font-bold text-slate-400">Registered Address</span>
              <p class="font-semibold text-slate-800 dark:text-slate-200">
                {{ customer.address || 'No address provided' }}
              </p>
            </div>
            <div
              v-if="resolveCustomerImage(customer)"
              class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-800/50 space-y-2 sm:col-span-3"
            >
              <span class="text-[10px] uppercase font-bold text-slate-400 block">Customer Profile / ID Document Photo</span>
              <div class="flex items-center gap-4">
                <img
                  :src="resolveCustomerImage(customer)!"
                  :alt="customer.name || customer.full_name"
                  class="w-20 h-20 rounded-2xl object-cover border border-slate-200 dark:border-slate-700 shadow-sm"
                >
                <div class="space-y-1">
                  <span class="font-semibold text-slate-800 dark:text-slate-200 block text-xs font-mono break-all">{{ customer.image }}</span>
                  <a
                    :href="resolveCustomerImage(customer)!"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-1.5 text-xs font-bold text-indigo-600 hover:text-indigo-700 dark:text-indigo-400"
                  >
                    <i class="ri-external-link-line" />
                    <span>Open Full Image</span>
                  </a>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Modals -->
      <!-- Create / Edit Booking Modal -->
      <BookingFormModal
        v-model:booking-form="bookingForm"
        :show="showBookingModal"
        :is-editing="isEditingBooking"
        :available-cars="availableCars"
        :submitting="submitting"
        :error-message="errorMessage"
        @close="showBookingModal = false"
        @save="saveBooking"
      />

      <!-- Record Payment Modal -->
      <PaymentFormModal
        v-model:payment-form="paymentForm"
        :show="showPaymentModal"
        :bookings="bookings"
        :submitting="submitting"
        :error-message="errorMessage"
        @close="showPaymentModal = false"
        @save="savePayment"
      />

      <!-- Edit Customer Profile Modal -->
      <CustomerFormModal
        :customer="props.customer"
        :show="showEditProfileModal"
        is-editing
        :submitting="submitting"
        :error-message="errorMessage"
        @close="showEditProfileModal = false"
        @save="saveCustomerProfile"
      />
    </div>
  </AdminLayout>
</template>
