<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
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
  credit: number
  status: string
}

interface Payment {
  id: number
  customer: string | null
  booking_id: number | null
  amount: number
  source: string
  reference: string | null
  date: string | null
  voided: boolean
  refundable: number
}

interface JournalEntry {
  id: number
  date: string
  kind: string
  customer: string | null
  customer_id: number | null
  booking_id: number | null
  payment_id: number | null
  reference: string | null
  debit: string
  credit: string
  amount: number
  running_balance: number
}

interface AccountBalance {
  label: string
  opening: number
  debits: number
  credits: number
  closing: number
}

const props = defineProps<{
  tab: 'invoices' | 'ledger' | 'payments'
  source: string | null
  currency: string
  accounts: Record<string, string>
  filters: { account?: string; from?: string; to?: string; booking_id?: number; customer_id?: number }
  statement: AccountBalance | null
  accountBalances: AccountBalance[]
  totals: { invoiced: number; outstanding: number; recorded: number; credits: number }
  entries: {
    data: Invoice[] | Payment[] | JournalEntry[]
    current_page: number
    last_page: number
    prev_page_url: string | null
    next_page_url: string | null
  }
}>()

const formatter = computed(() => new Intl.NumberFormat(undefined, { style: 'currency', currency: props.currency }))
const money = (amount: number) => formatter.value.format(amount)
const invoices = computed(() => props.tab === 'invoices' ? props.entries.data as Invoice[] : [])
const ledger = computed(() => props.tab === 'ledger' ? props.entries.data as JournalEntry[] : [])
const payments = computed(() => props.tab === 'payments' ? props.entries.data as Payment[] : [])
const filters = ref({
  account: props.filters.account ?? 'receivables',
  from: props.filters.from ?? '',
  to: props.filters.to ?? '',
  booking_id: props.filters.booking_id ?? '',
  customer_id: props.filters.customer_id ?? '',
})

const filterJournal = () => {
  const query = Object.fromEntries(Object.entries(filters.value).filter(([, value]) => value !== ''))
  router.get('/admin/finance', { tab: 'ledger', ...query }, { preserveScroll: true })
}

const refundPayment = ref<Payment | null>(null)
const refund = useForm({ amount: '', reference: '' })
const openRefund = (payment: Payment) => {
  refund.reset()
  refund.clearErrors()
  refundPayment.value = payment
}
const submitRefund = () => {
  if (!refundPayment.value) return
  refund.post('/admin/finance/payments/' + refundPayment.value.id + '/refunds', {
    preserveScroll: true,
    onSuccess: () => { refundPayment.value = null },
  })
}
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

      <dl class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div v-for="card in [
          { label: 'Invoiced', value: totals.invoiced },
          { label: 'Net payments', value: totals.recorded },
          { label: 'Customer credits', value: totals.credits },
          { label: 'Outstanding', value: totals.outstanding },
        ]" :key="card.label" class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
          <dt class="text-sm text-slate-600 dark:text-slate-300">{{ card.label }}</dt>
          <dd class="mt-1 text-2xl font-bold tabular-nums">{{ money(card.value) }}</dd>
        </div>
      </dl>

      <nav aria-label="Finance views" class="flex gap-2 border-b border-slate-200 dark:border-slate-700">
        <Link v-for="view in [{ key: 'ledger', label: 'General ledger' }, { key: 'invoices', label: 'Invoices' }, { key: 'payments', label: 'Payments' }]"
          :key="view.key" :href="'/admin/finance?tab=' + view.key" :aria-current="tab === view.key ? 'page' : undefined"
          class="border-b-2 px-4 py-2 text-sm font-semibold"
          :class="tab === view.key ? 'border-blue-600 text-blue-700 dark:text-blue-300' : 'border-transparent text-slate-600 dark:text-slate-300'">
          {{ view.label }}
        </Link>
      </nav>

      <nav v-if="tab === 'payments'" aria-label="Payment filters" class="flex flex-wrap gap-2 text-sm">
        <Link v-for="option in sources" :key="option.value"
          :href="'/admin/finance?tab=payments' + (option.value ? '&source=' + option.value : '')"
          :aria-current="(source ?? '') === option.value ? 'page' : undefined"
          class="rounded-lg px-3 py-2"
          :class="(source ?? '') === option.value ? 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-200' : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200'">
          {{ option.label }}
        </Link>
      </nav>

      <template v-if="tab === 'ledger'">
        <form class="flex flex-wrap items-end gap-3 text-sm" @submit.prevent="filterJournal">
          <label class="flex flex-col gap-1 font-medium">Balance account
            <select v-model="filters.account" class="rounded-lg border border-slate-300 bg-transparent px-2 py-2 dark:border-slate-600 dark:bg-slate-900">
              <option v-for="(label, key) in accounts" :key="key" :value="key">{{ label }}</option>
            </select>
          </label>
          <label class="flex flex-col gap-1 font-medium">From
            <input v-model="filters.from" type="date" class="rounded-lg border border-slate-300 bg-transparent px-2 py-2 dark:border-slate-600">
          </label>
          <label class="flex flex-col gap-1 font-medium">Through
            <input v-model="filters.to" type="date" :min="filters.from || undefined" class="rounded-lg border border-slate-300 bg-transparent px-2 py-2 dark:border-slate-600">
          </label>
          <label class="flex flex-col gap-1 font-medium">Customer ID
            <input v-model="filters.customer_id" type="number" min="1" class="w-28 rounded-lg border border-slate-300 bg-transparent px-2 py-2 dark:border-slate-600">
          </label>
          <label class="flex flex-col gap-1 font-medium">Booking ID
            <input v-model="filters.booking_id" type="number" min="1" class="w-28 rounded-lg border border-slate-300 bg-transparent px-2 py-2 dark:border-slate-600">
          </label>
          <button type="submit" class="rounded-lg bg-blue-700 px-4 py-2 font-semibold text-white">Apply filters</button>
          <Link href="/admin/finance?tab=ledger" class="rounded-lg px-2 py-2 underline">Reset</Link>
        </form>
        <div v-if="statement" class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-900">
          <h2 class="text-sm font-semibold">{{ statement.label }} statement</h2>
          <p class="mt-1 text-xs text-slate-600 dark:text-slate-400">Balances are shown as debits less credits.</p>
          <dl class="mt-3 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
            <div><dt>Opening balance</dt><dd class="font-semibold tabular-nums">{{ money(statement.opening) }}</dd></div>
            <div><dt>Period debits</dt><dd class="font-semibold tabular-nums">{{ money(statement.debits) }}</dd></div>
            <div><dt>Period credits</dt><dd class="font-semibold tabular-nums">{{ money(statement.credits) }}</dd></div>
            <div><dt>Closing balance</dt><dd class="font-semibold tabular-nums">{{ money(statement.closing) }}</dd></div>
          </dl>
        </div>
      </template>

      <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
        <table v-if="tab === 'invoices'" class="w-full whitespace-nowrap text-left text-sm [&_td]:p-3 [&_th]:p-3">
          <thead class="bg-slate-50 dark:bg-slate-800">
            <tr><th>Invoice</th><th>Customer</th><th>Vehicle / dates</th><th>Total</th><th>Received</th><th>Due</th><th>Credit</th><th>Status</th><th>Actions</th></tr>
          </thead>
          <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
            <tr v-for="invoice in invoices" :key="invoice.id">
              <td><a :href="'/admin/finance/invoices/' + invoice.id" class="font-semibold text-blue-700 underline dark:text-blue-300">{{ invoice.number }} PDF</a></td>
              <td><Link v-if="invoice.customer_id && invoice.customer" :href="'/admin/customers/' + invoice.customer_id" class="underline">{{ invoice.customer }}</Link><span v-else>—</span></td>
              <td>{{ invoice.vehicle || '—' }} <small class="block">{{ invoice.pickup_date }} – {{ invoice.return_date }}</small></td>
              <td>{{ money(invoice.total) }}</td><td>{{ money(invoice.received) }}</td><td>{{ money(invoice.balance) }}</td><td>{{ money(invoice.credit) }}</td><td>{{ invoice.status }}</td>
              <td><Link v-if="invoice.balance > 0 && invoice.customer_id && invoice.customer"
                :href="'/admin/customers/' + invoice.customer_id + '?payment_booking=' + invoice.id"
                class="font-semibold text-blue-700 underline dark:text-blue-300">Record payment</Link></td>
            </tr>
            <tr v-if="!invoices.length"><td colspan="9" class="text-center text-slate-500">No rental invoices yet.</td></tr>
          </tbody>
        </table>

        <table v-else-if="tab === 'ledger'" class="w-full whitespace-nowrap text-left text-sm [&_td]:p-3 [&_th]:p-3">
          <thead class="bg-slate-50 dark:bg-slate-800">
            <tr><th>Journal entry</th><th>Customer / booking</th><th>Debit account</th><th>Debit</th><th>Credit account</th><th>Credit</th><th>Running balance</th></tr>
          </thead>
          <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
            <tr v-for="entry in ledger" :key="entry.id">
              <td><span class="font-medium">#{{ entry.id }} · {{ entry.kind }}</span><small class="block text-slate-500">{{ entry.date }} · {{ entry.reference || '—' }}</small></td>
              <td>
                <Link v-if="entry.customer_id" :href="'/admin/finance?tab=ledger&customer_id=' + entry.customer_id" class="underline">{{ entry.customer || 'Customer #' + entry.customer_id }}</Link>
                <span v-else>—</span>
                <Link v-if="entry.booking_id" :href="'/admin/finance?tab=ledger&booking_id=' + entry.booking_id" class="block text-xs underline">Booking #{{ entry.booking_id }}</Link>
              </td>
              <td>{{ entry.debit }}</td><td class="tabular-nums">{{ money(entry.amount) }}</td>
              <td>{{ entry.credit }}</td><td class="tabular-nums">{{ money(entry.amount) }}</td>
              <td class="font-semibold tabular-nums">{{ money(entry.running_balance) }}</td>
            </tr>
            <tr v-if="!ledger.length"><td colspan="7" class="text-center text-slate-500">No journal entries match these filters.</td></tr>
          </tbody>
        </table>

        <table v-else class="w-full whitespace-nowrap text-left text-sm [&_td]:p-3 [&_th]:p-3">
          <thead class="bg-slate-50 dark:bg-slate-800">
            <tr><th>Entry</th><th>Date</th><th>Customer</th><th>Booking</th><th>Reference</th><th>Amount</th><th>Source</th><th>Status</th><th>Actions</th></tr>
          </thead>
          <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
            <tr v-for="entry in payments" :key="entry.id">
              <td>#{{ entry.id }}</td><td>{{ entry.date || '—' }}</td><td>{{ entry.customer || '—' }}</td>
              <td>{{ entry.booking_id ? '#' + entry.booking_id : 'Unallocated' }}</td><td>{{ entry.reference || '—' }}</td>
              <td>{{ money(entry.amount) }}</td><td>{{ sourceLabel(entry.source) }}</td><td>{{ entry.voided ? 'Voided' : 'Active' }}</td>
              <td><button v-if="entry.refundable > 0" type="button" class="font-semibold text-blue-700 underline dark:text-blue-300" @click="openRefund(entry)">Record refund</button></td>
            </tr>
            <tr v-if="!payments.length"><td colspan="9" class="text-center text-slate-500">No payments match this view.</td></tr>
          </tbody>
        </table>
      </div>

      <form v-if="refundPayment" class="max-w-lg space-y-3 rounded-xl border border-slate-200 p-4 text-sm dark:border-slate-700" @submit.prevent="submitRefund">
        <h2 class="font-semibold">Record refund for payment #{{ refundPayment.id }}</h2>
        <p class="text-slate-600 dark:text-slate-400">Record a refund already issued. Remaining refundable amount: {{ money(refundPayment.refundable) }}.</p>
        <label class="block">Refund amount
          <input v-model="refund.amount" type="number" min="0.01" step="0.01" :max="refundPayment.refundable" required
            class="mt-1 block w-full rounded-lg border border-slate-300 bg-transparent px-3 py-2 dark:border-slate-600">
        </label>
        <p v-if="refund.errors.amount" role="alert" class="text-red-600">{{ refund.errors.amount }}</p>
        <label class="block">Refund reference
          <input v-model="refund.reference" required maxlength="100"
            class="mt-1 block w-full rounded-lg border border-slate-300 bg-transparent px-3 py-2 dark:border-slate-600">
        </label>
        <p v-if="refund.errors.reference" role="alert" class="text-red-600">{{ refund.errors.reference }}</p>
        <div class="flex gap-3">
          <button type="submit" :disabled="refund.processing" class="rounded-lg bg-blue-700 px-4 py-2 font-semibold text-white">Record refund</button>
          <button type="button" class="px-2 py-2 underline" @click="refundPayment = null">Cancel</button>
        </div>
      </form>

      <section v-if="tab === 'ledger'" class="overflow-x-auto rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
        <h2 class="text-sm font-semibold">Account balances</h2>
        <table class="mt-2 w-full whitespace-nowrap text-left text-sm [&_td]:p-2 [&_th]:p-2">
          <thead><tr><th>Account</th><th>Opening</th><th>Debits</th><th>Credits</th><th>Closing</th></tr></thead>
          <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
            <tr v-for="account in accountBalances" :key="account.label" class="tabular-nums">
              <td>{{ account.label }}</td><td>{{ money(account.opening) }}</td><td>{{ money(account.debits) }}</td><td>{{ money(account.credits) }}</td><td>{{ money(account.closing) }}</td>
            </tr>
          </tbody>
        </table>
      </section>

      <nav v-if="entries.last_page > 1" class="flex items-center gap-4 text-sm" aria-label="Finance pagination">
        <Link v-if="entries.prev_page_url" :href="entries.prev_page_url" class="text-blue-700 underline dark:text-blue-300">Previous</Link>
        <span>Page {{ entries.current_page }} of {{ entries.last_page }}</span>
        <Link v-if="entries.next_page_url" :href="entries.next_page_url" class="text-blue-700 underline dark:text-blue-300">Next</Link>
      </nav>
    </section>
  </AdminLayout>
</template>
