<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { ChCard, ChButton } from '@/design-system'
import { useLedger, read, money, failure } from './ledger'
import { useAuthStore } from '@/stores/auth.store'
import { financialReports } from '@/router/financialReports'
import YearField from './YearField.vue'
interface Entry {
  name: string
  total: string
  count?: number
  paid?: string
}
type Group =
  | 'income'
  | 'expenses'
  | 'budget'
  | 'actual'
  | 'contributions'
  | 'pledges'
  | 'assets'
  | 'liabilities'
type Report = { totals: Record<string, number> } & Partial<Record<Group, Entry[]>>
const definitions: { key: string; label: string; groups: Group[]; metrics: Record<string, string> }[] =
  [
    {
      key: 'income-statement',
      label: 'Income statement',
      groups: ['income', 'expenses'],
      metrics: { income: 'Contributions', expense: 'Approved expenses', net: 'Net income' },
    },
    {
      key: 'budget-vs-actual',
      label: 'Budget vs actual',
      groups: ['budget', 'actual'],
      metrics: {
        budget: 'Approved expense budget',
        actual: 'Actual spending',
        net: 'Remaining budget',
      },
    },
    {
      key: 'expense-summary',
      label: 'Expense summary',
      groups: ['expenses', 'budget'],
      metrics: { expenses: 'Approved expenses', budget: 'Approved expense budget' },
    },
    {
      key: 'contribution-summary',
      label: 'Contribution summary',
      groups: ['contributions', 'pledges'],
      metrics: { contributions: 'Contributions', pledges: 'Pledged' },
    },
    {
      key: 'balance-sheet',
      label: 'Balance sheet · operating summary',
      groups: ['assets', 'liabilities'],
      metrics: {
        assets: 'Contributions',
        liabilities: 'Approved expenses',
        equity: 'Operating surplus / deficit',
      },
    },
  ]
const auth = useAuthStore()
const reports = definitions.filter(item => auth.hasPermission(financialReports[item.key]!))
const labels: Record<string, string> = {
  income: 'Giving by type',
  expenses: 'Spending by category',
  budget: 'Approved expense lines',
  actual: 'Actual expenses by category',
  contributions: 'Contributions by type',
  pledges: 'Pledges by type',
  assets: 'Recorded income',
  liabilities: 'Recorded spending',
}
const { year, years, period, error, busy } = useLedger('finance')
const selection = ref(0),
  report = ref<Report>()
const config = computed(() => reports[selection.value]!)
let seq = 0
watch([year, selection], async () => {
  if (!year.value) return
  const request = ++seq
  busy.value = true
  error.value = ''
  report.value = undefined
  try {
    const result = await read<Report>('finance/' + config.value.key + '/' + year.value)
    if (request === seq) report.value = result
  } catch (e) {
    if (request === seq) error.value = failure(e)
  } finally {
    if (request === seq) busy.value = false
  }
})
function printReport() {
  window.print()
}
</script>
<template>
  <section class="ledger">
    <header>
      <h1>Financial Reports</h1>
      <div class="actions">
        <ChButton variant="outline" :disabled="!report" @click="printReport">Print report</ChButton>
      </div>
    </header>
    <ChCard>
      <div class="toolbar">
        <YearField v-model="year" :years="years" />
        <label
          >Report<select v-model="selection">
            <option v-for="(r, i) in reports" :key="r.key" :value="i">{{ r.label }}</option>
          </select></label
        >
      </div>
      <p v-if="busy">Preparing report…</p>
      <p v-else-if="error" role="alert">{{ error }}</p>
      <template v-else-if="report">
        <h1>{{ config.label }}</h1>
        <p>{{ period?.BranchName }} · {{ period?.StartDate }} – {{ period?.EndDate }}</p>
        <article v-if="config.key === 'balance-sheet'">
          Only recorded income and approved spending are available. A full balance sheet requires
          asset, liability and equity account balances.
        </article>
        <article v-else-if="config.key === 'contribution-summary'">
          Pledges are commitments. Only contributions count toward income.
        </article>
        <article v-else>
          Figures cover the entire fiscal year. Spending includes approved expenses only.
        </article>
        <div class="metrics">
          <div v-for="(label, key) in config.metrics" :key="key">
            <small>{{ label }}</small
            ><strong>{{ money(report.totals[key] ?? 0) }}</strong>
          </div>
        </div>
      </template>
    </ChCard>
    <div v-if="report" class="grid">
      <ChCard v-for="group in config.groups" :key="group">
        <h2>{{ labels[group] }}</h2>
        <p v-if="!report[group]?.length">No records for this period.</p>
        <article v-for="(row, i) in report[group]" :key="i">
          <div class="info">
            {{ row.name }}<small v-if="row.count"> · {{ row.count }} entries</small>
            <p v-if="row.paid != null">{{ money(row.paid) }} paid</p>
          </div>
          <strong>{{ money(row.total) }}</strong>
        </article>
      </ChCard>
    </div>
  </section>
</template>
<style scoped src="./ledger.css"></style>
