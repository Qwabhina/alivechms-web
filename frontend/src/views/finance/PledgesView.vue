<script setup lang="ts">
import { ref, watch } from 'vue'
import { ChCard, ChButton, ChModal, ChPagination, useToast } from '@/design-system'
import { useLedger, read, money, failure, today, type Choice } from './ledger'
import YearField from './YearField.vue'

interface Pledge {
  PledgeID: number
  MbrFirstName: string
  MbrFamilyName: string
  PledgeTypeName: string
  PledgeAmount: string
  PledgeDate: string
  DueDate: string
  Status: string
  TotalPaid: string
  balance: number
  Description: string
  payments: {
    PaymentID: number
    PaymentDate: string
    PaymentAmount: string
    Notes: string
    ContributionID: number
    RecorderFirstName: string
    RecorderFamilyName: string
  }[]
}
const {
  year,
  years,
  period,
  active,
  can,
  categories,
  busy,
  error,
  page,
  total,
  limit,
  list,
  write,
  saving,
} = useLedger('pledge')
const toast = useToast()
const rows = ref<Pledge[]>([]),
  status = ref(''),
  stats = ref<Record<string, number>>({}),
  detail = ref<Pledge>()
const reload = list<Pledge>(
  () => ({ status: status.value }),
  (items, summary) => {
    rows.value = items
    stats.value = summary
  },
  true,
)
const mode = ref(''),
  query = ref(''),
  members = ref<Choice[]>([])
const form = ref({
  amount: '',
  pledge_date: today,
  due_date: '',
  description: '',
  member_id: 0,
  pledge_type_id: 0,
})
const payment = ref({ amount: '', payment_date: today, notes: '', contribution_id: '' })
let request = 0
watch([year, status, page], () => {
  request++
  detail.value = undefined
  mode.value = ''
})
async function open(id: number) {
  const seq = ++request
  try {
    const data = await read<Pledge>('pledge/view/' + id)
    if (seq === request) detail.value = data
  } catch (e) {
    toast.error(failure(e))
  }
}
async function find() {
  const seq = ++request
  members.value = []
  form.value.member_id = 0
  try {
    const result = await read<Choice[]>('pledge/members', { year: year.value, q: query.value })
    if (seq === request) members.value = result
  } catch (e) {
    toast.error(failure(e))
  }
}
function edit(action: string) {
  if (action.startsWith('New ')) detail.value = undefined
  mode.value = action
  const p = detail.value
  form.value = {
    amount: p?.PledgeAmount ?? '',
    pledge_date: p?.PledgeDate ?? today,
    due_date: p?.DueDate ?? '',
    description: p?.Description ?? '',
    member_id: 0,
    pledge_type_id: 0,
  }
  payment.value = { amount: '', payment_date: today, notes: '', contribution_id: '' }
  if (!p) {
    query.value = ''
    void find()
  }
}
async function changed() {
  mode.value = ''
  const id = detail.value?.PledgeID
  await reload()
  if (id && rows.value.some((p) => p.PledgeID === id)) await open(id)
  else detail.value = undefined
}
function save() {
  const id = detail.value?.PledgeID
  if (mode.value === 'Record payment') void write('post', 'payment/' + id, payment.value, changed)
  else if (id) void write('put', 'update/' + id, form.value, changed)
  else void write('post', 'create', { ...form.value, fiscal_year_id: year.value }, changed)
}
</script>
<template>
  <section class="ledger">
    <header>
      <div>
        <h1>Pledges &amp; Payments</h1>
        <p>Track commitments, payments and outstanding balances.</p>
      </div>
      <ChButton
        v-if="active && can('pledges.create')"
        :disabled="saving"
        @click="edit('New pledge')"
        >New pledge</ChButton
      >
    </header>
    <ChCard>
      <div class="toolbar">
        <YearField v-model="year" :years="years" />
        <label
          >Status<select v-model="status">
            <option value="">All statuses</option>
            <option>Active</option>
            <option>Fulfilled</option>
          </select></label
        >
      </div>
      <div v-if="!busy && !error" class="metrics">
        <div>
          <small>Year pledged</small><strong>{{ money(stats.total_amount ?? 0) }}</strong>
        </div>
        <div>
          <small>Payments</small><strong>{{ money(stats.payments_total ?? 0) }}</strong>
        </div>
        <div>
          <small>Outstanding</small><strong>{{ money(stats.outstanding_amount ?? 0) }}</strong>
        </div>
      </div>
    </ChCard>
    <ChCard>
      <p v-if="busy">Loading pledges…</p>
      <p v-else-if="error" role="alert">{{ error }}</p>
      <template v-else-if="detail">
        <header>
          <h1>{{ detail.MbrFirstName }} {{ detail.MbrFamilyName }}</h1>
          <ChButton variant="outline" :disabled="saving" @click="detail = undefined"
            >All pledges</ChButton
          >
        </header>
        <p>
          {{ detail.PledgeTypeName }} · {{ detail.Status }} · {{ detail.PledgeDate }} · Due
          {{ detail.DueDate || 'unspecified' }}
        </p>
        <p>{{ detail.Description }}</p>
        <h2>{{ money(detail.balance) }} remaining of {{ money(detail.PledgeAmount) }}</h2>
        <div v-if="active && detail.Status === 'Active'" class="actions">
          <ChButton v-if="can('pledges.edit')" variant="outline" @click="edit('Edit pledge')"
            >Edit pledge</ChButton
          >
          <ChButton v-if="can('pledges.record_payment')" @click="edit('Record payment')"
            >Record payment</ChButton
          >
        </div>
        <h2>Payment history</h2>
        <p v-if="!detail.payments.length">No payments recorded.</p>
        <article v-for="p in detail.payments" :key="p.PaymentID">
          <div class="info">
            {{ p.PaymentDate }} · {{ p.RecorderFirstName }} {{ p.RecorderFamilyName }}
            <p v-if="p.ContributionID">Contribution #{{ p.ContributionID }}</p>
            <p>{{ p.Notes }}</p>
          </div>
          <strong>{{ money(p.PaymentAmount) }}</strong>
        </article>
      </template>
      <template v-else>
        <p>{{ total }} {{ total === 1 ? 'pledge' : 'pledges' }}</p>
        <article v-for="p in rows" :key="p.PledgeID">
          <div class="info">
            <strong>{{ p.MbrFirstName }} {{ p.MbrFamilyName }}</strong>
            <p>{{ p.PledgeTypeName }} · Due {{ p.DueDate || 'unspecified' }}</p>
          </div>
          <span class="pill" :class="p.Status">{{ p.Status }}</span>
          <div>
            <strong>{{ money(Number(p.PledgeAmount) - Number(p.TotalPaid)) }} left</strong>
            <p>of {{ money(p.PledgeAmount) }}</p>
          </div>
          <ChButton variant="outline" size="sm" @click="open(p.PledgeID)">Payments</ChButton>
        </article>
        <ChPagination :page="page" :page-size="limit" :total="total" @update:page="page = $event" />
      </template>
    </ChCard>
    <ChModal :open="!!mode" :title="mode" @close="!saving && (mode = '')">
      <form @submit.prevent="save">
        <template v-if="mode === 'Record payment' && detail">
          <p>
            {{ detail.MbrFirstName }} {{ detail.MbrFamilyName }} ·
            {{ money(detail.balance) }} remaining
          </p>
          <label
            >Amount (GHS)<input
              v-model="payment.amount"
              type="number"
              min=".01"
              step=".01"
              :max="Number(detail.balance).toFixed(2)"
              required
          /></label>
          <label
            >Payment date<input
              v-model="payment.payment_date"
              type="date"
              :min="detail.PledgeDate"
              :max="today"
              required
          /></label>
          <label
            >Existing contribution ID (optional)<input
              v-model="payment.contribution_id"
              type="number"
              min="1"
          /></label>
          <small
            >Link a matching contribution by member, date and amount. This entry reduces the pledge
            balance only. Income comes from contributions.</small
          >
          <label>Notes<textarea v-model="payment.notes" maxlength="1000" /></label>
        </template>
        <template v-else>
          <template v-if="!detail">
            <label
              >Member search<input
                v-model="query"
                placeholder="Name or member number"
                @keydown.enter.prevent="find"
            /></label>
            <ChButton variant="outline" @click="find">Find members</ChButton>
            <label
              >Member<select v-model="form.member_id" required>
                <option :value="0" disabled>Choose member (first 50 matches)</option>
                <option v-for="m in members" :key="m.id" :value="m.id">{{ m.label }}</option>
              </select></label
            >
            <label
              >Pledge type<select v-model="form.pledge_type_id" required>
                <option :value="0" disabled>Choose type</option>
                <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.label }}</option>
              </select></label
            >
          </template>
          <label
            >Amount (GHS)<input v-model="form.amount" type="number" min=".01" step=".01" required
          /></label>
          <div class="grid">
            <label
              >Pledge date<input
                v-model="form.pledge_date"
                type="date"
                :min="period?.StartDate"
                :max="today"
                required
            /></label>
            <label
              >Due date<input v-model="form.due_date" type="date" :min="form.pledge_date"
            /></label>
          </div>
          <label>Description<textarea v-model="form.description" maxlength="1000" /></label>
        </template>
        <ChButton
          type="submit"
          :disabled="saving || (!detail && (!form.member_id || !form.pledge_type_id))"
          >Save</ChButton
        >
      </form>
    </ChModal>
  </section>
</template>
<style scoped src="./ledger.css"></style>
