<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ChButton, ChCard } from '@/design-system'
import { useLedger, today, read, failure, type ExpenseRow } from './ledger'
import YearField from './YearField.vue'
const route = useRoute(),
  router = useRouter(),
  id = Number(route.params.id || 0)
const { year, years, period, active, categories, write, saving, busy, error, can } = useLedger(
  'expense',
  !id,
)
const form = ref({ title: '', purpose: '', amount: '', expense_date: today, category_id: 0 })
const loaded = ref(!id)
onMounted(async () => {
  if (!id) return
  try {
    const e = await read<ExpenseRow>('expense/view/' + id)
    form.value = {
      title: e.ExpenseTitle,
      purpose: e.ExpensePurpose,
      amount: e.ExpenseAmount,
      expense_date: e.ExpenseDate,
      category_id: e.CategoryID,
    }
    fixed.value = Number(e.FiscalYearID)
    loaded.value = true
  } catch (e) {
    error.value = failure(e)
  }
})
const fixed = ref(0)
function back() {
  if (id) void router.push({ name: 'expenses-detail', params: { id }, query: route.query })
  else
    void router.push(can('expenses.view') ? { name: 'expenses', query: { year: year.value } } : '/')
}
function save() {
  void write(
    id ? 'put' : 'post',
    id ? 'update/' + id : 'create',
    { ...form.value, fiscal_year_id: fixed.value || year.value },
    back,
  )
}
</script>
<template>
  <section class="ledger">
    <header>
      <h1>{{ id ? 'Edit' : 'Record' }} Expense</h1>
      <ChButton variant="outline" @click="back">Cancel</ChButton>
    </header>
    <p v-if="error" role="alert">{{ error }}</p>
    <ChCard v-else-if="loaded && !busy">
      <form @submit.prevent="save">
        <YearField v-if="!id" v-model="year" :years="years" />
        <p v-else>{{ years.find((y) => y.FiscalYearID == fixed)?.FiscalYearName }}</p>
        <label>Title<input v-model.trim="form.title" maxlength="100" required /></label>
        <div class="grid">
          <label
            >Category<select v-model="form.category_id" required>
              <option disabled :value="0">Choose category</option>
              <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.label }}</option>
            </select></label
          >
          <label
            >Amount (GHS)<input v-model="form.amount" type="number" min=".01" step=".01" required
          /></label>
          <label
            >Date<input
              v-model="form.expense_date"
              type="date"
              :min="id ? undefined : period?.StartDate"
              :max="today"
              required
          /></label>
        </div>
        <label>Purpose<textarea v-model="form.purpose" maxlength="1000" /></label>
        <ChButton type="submit" :disabled="saving || (!id && !active) || !form.category_id"
          >Save pending expense</ChButton
        >
      </form>
    </ChCard>
  </section>
</template>
<style scoped src="./ledger.css"></style>
