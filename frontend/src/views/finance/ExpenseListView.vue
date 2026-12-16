<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ChButton, ChCard, ChPagination } from '@/design-system'
import { useLedger, money, type ExpenseRow } from './ledger'
import YearField from './YearField.vue'

const route = useRoute(),
  router = useRouter()
const queue = computed(() => route.name === 'expense-approvals')
const { year, years, active, can, categories, busy, error, page, total, limit, list } =
  useLedger('expense')
const rows = ref<ExpenseRow[]>([]),
  stats = ref<Record<string, number>>({})
const status = ref(''),
  category = ref(''),
  term = ref(''),
  search = ref(''),
  start = ref(''),
  end = ref(''),
  sort = ref('ExpenseDate')
list<ExpenseRow>(
  () => ({
    status: queue.value ? 'Pending' : status.value,
    category_id: category.value,
    search: search.value,
    start_date: start.value,
    end_date: end.value,
    sort_by: sort.value,
  }),
  (items, summary) => {
    rows.value = items
    stats.value = summary
  },
  true,
)
function clear() {
  term.value = search.value = status.value = category.value = start.value = end.value = ''
}
</script>
<template>
  <section class="ledger">
    <header>
      <div>
        <h1>{{ queue ? 'Expense Approvals' : 'Expenses' }}</h1>
        <p>
          {{
            queue
              ? 'Review pending requests for the selected branch.'
              : 'Browse requests and approved spending.'
          }}
        </p>
      </div>
      <div class="actions">
        <ChButton
          v-if="can('fiscal_years.view')"
          variant="outline"
          @click="router.push('/settings/fiscal-years')"
          >Fiscal Years</ChButton
        >
        <ChButton
          v-if="!queue && active && can('expenses.create')"
          @click="router.push({ name: 'expenses-create', query: { year } })"
          >Record Expense</ChButton
        >
      </div>
    </header>
    <ChCard>
      <div class="toolbar">
        <YearField v-model="year" :years="years" />
        <label v-if="!queue"
          >Status<select v-model="status">
            <option value="">All statuses</option>
            <option
              v-for="s in ['Pending', 'Approved', 'Rejected', 'Cancelled', 'Declined']"
              :key="s"
            >
              {{ s }}
            </option>
          </select></label
        >
        <label
          >Category<select v-model="category">
            <option value="">All categories</option>
            <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.label }}</option>
          </select></label
        >
      </div>
      <div v-if="!busy && !error" class="metrics">
        <div v-for="key in ['approved', 'pending', 'rejected']" :key="key">
          <small>{{ key.toUpperCase() }} · {{ stats[key + '_count'] }} this year</small
          ><strong>{{ money(stats[key + '_total'] ?? 0) }}</strong>
        </div>
      </div>
    </ChCard>
    <ChCard>
      <div class="toolbar">
        <label
          >Search<input
            v-model="term"
            placeholder="Title or purpose"
            @keyup.enter="search = term"
            @input="!term && (search = '')"
        /></label>
        <label>From<input v-model="start" type="date" /></label
        ><label>Through<input v-model="end" type="date" /></label>
        <label
          >Sort by<select v-model="sort">
            <option value="ExpenseDate">Newest first</option>
            <option value="ExpenseAmount">Highest amount</option>
          </select></label
        >
        <ChButton @click="search = term">Search</ChButton
        ><ChButton variant="ghost" @click="clear">Reset</ChButton>
      </div>
      <p v-if="busy">Loading expenses…</p>
      <p v-else-if="error" role="alert">{{ error }}</p>
      <template v-else>
        <p>{{ total }} matching {{ total === 1 ? 'expense' : 'expenses' }}</p>
        <article v-for="e in rows" :key="e.ExpenseID">
          <div class="info">
            <strong>{{ e.ExpenseTitle }}</strong>
            <p>{{ e.CategoryName }} · {{ e.ExpenseDate }}</p>
          </div>
          <span class="pill" :class="e.ExpenseStatus">{{ e.ExpenseStatus }}</span
          ><strong>{{ money(e.ExpenseAmount) }}</strong>
          <ChButton
            size="sm"
            variant="outline"
            @click="
              router.push({
                name: 'expenses-detail',
                params: { id: e.ExpenseID },
                query: { year, queue: queue ? '1' : undefined },
              })
            "
            >{{ queue ? 'Review' : 'Details' }}</ChButton
          >
        </article>
        <ChPagination :page="page" :page-size="limit" :total="total" @update:page="page = $event" />
      </template>
    </ChCard>
  </section>
</template>
<style scoped src="./ledger.css"></style>
