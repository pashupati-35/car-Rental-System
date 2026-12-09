<script setup lang="ts">
import { computed } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import AdminLayout from '@/layouts/AdminLayout.vue'

interface Invoice {
  id: number
  number: string
  customer: string | null
  customer_id: number | null
  vehicle: string
  pickup_date: string | null
  return_date: string | null
  total: number
  received: number
  balance: number
  status: string
}

interface Entry {
  id: number
  customer: string | null
  booking_id: number | null
  amount: number
  source: string
  reference: string | null
  date: string | null
  voided: boolean
}

const props = defineProps<{
  tab: 'invoices' | 'ledger'
  source: string | null
  currency: string
  totals: { invoiced: number; outstanding: number; recorded: number }
  entries: {
    data: Invoice[] | Entry[]
    current_page: number
    last_page: number
    prev_page_url: string | null
    next_page_url: string | null
  }
}>()

const formatter = computed(() => new Intl.NumberFormat(undefined, { style: 'currency', currency: props.currency }))
const money = (amount: number) => formatter.value.format(amount)
const invoices = computed(() => props.tab === 'invoices' ? props.entries.data as Invoice[] : [])
const ledger = computed(() => props.tab === 'ledger' ? props.entries.data as Entry[] : [])
const sources = [
  { value: '', label: 'All entries' },
  { value: 'manual', label: 'Recorded' },
  { value: 'legacy', label: 'Legacy / unverified' },
  { value: 'demo', label: 'Demo' },
]
const sourceLabel = (source: string) => sources.find(option => option.value === source)?.label ?? source
</script>

<template>
  <AdminLayout>
    <Head title="Finance" />
    <section class="space-y-5">
      <header>
        <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Finance</h1>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Rental invoices, balances, and recorded payments</p>
      </header>

      <dl class="grid gap-3 sm:grid-cols-3">
        <div v-for="card in [
          { label: 'Invoiced', value: totals.invoiced },
          { label: 'Recorded payments', value: totals.recorded },
          { label: 'Outstanding', value: totals.outstanding },
        ]" :key="card.label" class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
          <dt class="text-sm text-slate-600 dark:text-slate-300">{{ card.label }}</dt>
          <dd class="mt-1 text-2xl font-bold tabular-nums">{{ money(card.value) }}</dd>
        </div>
      </dl>

      <nav aria-label="Finance views" class="flex gap-2 border-b border-slate-200 dark:border-slate-700">
        <Link v-for="view in [{ key: 'invoices', label: 'Invoices' }, { key: 'ledger', label: 'Payment ledger' }]"
          :key="view.key" :href="'/admin/finance?tab=' + view.key" :aria-current="tab === view.key ? 'page' : undefined"
          class="border-b-2 px-4 py-2 text-sm font-semibold"
          :class="tab === view.key ? 'border-blue-600 text-blue-700 dark:text-blue-300' : 'border-transparent text-slate-600 dark:text-slate-300'">
          {{ view.label }}
        </Link>
      </nav>

      <nav v-if="tab === 'ledger'" aria-label="Ledger entry filters" class="flex flex-wrap gap-2 text-sm">
        <Link v-for="option in sources" :key="option.value"
          :href="'/admin/finance?tab=ledger' + (option.value ? '&source=' + option.value : '')"
          :aria-current="(source ?? '') === option.value ? 'page' : undefined"
          class="rounded-lg px-3 py-2"
          :class="(source ?? '') === option.value ? 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-200' : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200'">
          {{ option.label }}
        </Link>
      </nav>

      <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
        <table v-if="tab === 'invoices'" class="w-full whitespace-nowrap text-left text-sm [&_td]:p-3 [&_th]:p-3">
          <thead class="bg-slate-50 dark:bg-slate-800">
            <tr><th>Invoice</th><th>Customer</th><th>Vehicle / dates</th><th>Total</th><th>Received</th><th>Balance</th><th>Status</th><th>Actions</th></tr>
          </thead>
          <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
            <tr v-for="invoice in invoices" :key="invoice.id">
              <td><a :href="'/admin/finance/invoices/' + invoice.id" class="font-semibold text-blue-700 underline dark:text-blue-300">{{ invoice.number }} PDF</a></td>
              <td><Link v-if="invoice.customer_id && invoice.customer" :href="'/admin/customers/' + invoice.customer_id" class="underline">{{ invoice.customer }}</Link><span v-else>—</span></td>
              <td>{{ invoice.vehicle || '—' }} <small class="block">{{ invoice.pickup_date }} – {{ invoice.return_date }}</small></td>
              <td>{{ money(invoice.total) }}</td><td>{{ money(invoice.received) }}</td><td>{{ money(invoice.balance) }}</td><td>{{ invoice.status }}</td>
              <td><Link v-if="invoice.balance > 0 && invoice.customer_id && invoice.customer"
                :href="'/admin/customers/' + invoice.customer_id + '?payment_booking=' + invoice.id"
                class="font-semibold text-blue-700 underline dark:text-blue-300">Record payment</Link></td>
            </tr>
            <tr v-if="!invoices.length"><td colspan="8" class="text-center text-slate-500">No rental invoices yet.</td></tr>
          </tbody>
        </table>

        <table v-else class="w-full whitespace-nowrap text-left text-sm [&_td]:p-3 [&_th]:p-3">
          <thead class="bg-slate-50 dark:bg-slate-800">
            <tr><th>Entry</th><th>Date</th><th>Customer</th><th>Booking</th><th>Reference</th><th>Amount</th><th>Source</th><th>Status</th></tr>
          </thead>
          <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
            <tr v-for="entry in ledger" :key="entry.id">
              <td>#{{ entry.id }}</td><td>{{ entry.date || '—' }}</td><td>{{ entry.customer || '—' }}</td>
              <td>{{ entry.booking_id ? '#' + entry.booking_id : 'Unallocated' }}</td><td>{{ entry.reference || '—' }}</td>
              <td>{{ money(entry.amount) }}</td><td>{{ sourceLabel(entry.source) }}</td><td>{{ entry.voided ? 'Voided' : 'Active' }}</td>
            </tr>
            <tr v-if="!ledger.length"><td colspan="8" class="text-center text-slate-500">No payments match this view.</td></tr>
          </tbody>
        </table>
      </div>

      <nav v-if="entries.last_page > 1" class="flex items-center gap-4 text-sm" aria-label="Finance pagination">
        <Link v-if="entries.prev_page_url" :href="entries.prev_page_url" class="text-blue-700 underline dark:text-blue-300">Previous</Link>
        <span>Page {{ entries.current_page }} of {{ entries.last_page }}</span>
        <Link v-if="entries.next_page_url" :href="entries.next_page_url" class="text-blue-700 underline dark:text-blue-300">Next</Link>
      </nav>
    </section>
  </AdminLayout>
</template>
