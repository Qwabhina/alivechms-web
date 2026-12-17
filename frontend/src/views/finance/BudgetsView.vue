<script setup lang="ts">
import { ref, watch } from 'vue'
import { ChCard, ChButton, ChModal, ChPagination, confirm, useToast } from '@/design-system'
import { useLedger, read, money, failure } from './ledger'
import YearField from './YearField.vue'

interface Item {
  ItemID: number
  ItemName: string
  Amount: string
  CategoryType: string
  SubcategoryID: number
}
interface Budget {
  BudgetID: number
  BudgetTitle: string
  TotalAmount: string
  BudgetStatus: string
  BudgetSummary: string
  items: Item[]
  history: {
    ApprovalID: number
    Reviewer: string
    ApprovalStatus: string
    ApprovedAt: string
    ApprovalComments: string
  }[]
}
const {
  year,
  years,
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
} = useLedger('budget')
const toast = useToast()
const rows = ref<Budget[]>([]),
  status = ref(''),
  detail = ref<Budget>()
const reload = list<Budget>(
  () => ({ status: status.value }),
  (items) => (rows.value = items),
)
const mode = ref(''),
  remarks = ref(''),
  title = ref(''),
  description = ref(''),
  itemId = ref(0)
const line = ref({ category: '', amount: '', subcategory_id: 0 })
let request = 0
watch([year, status, page], () => {
  request++
  detail.value = undefined
  mode.value = ''
})
async function open(id: number) {
  const seq = ++request
  remarks.value = ''
  try {
    const data = await read<Budget>('budget/view/' + id)
    if (seq === request) detail.value = data
  } catch (e) {
    toast.error(failure(e))
  }
}
function edit(action: string, item?: Item) {
  if (action.startsWith('New ')) detail.value = undefined
  mode.value = action
  title.value = detail.value?.BudgetTitle ?? ''
  description.value = detail.value?.BudgetSummary ?? ''
  itemId.value = item?.ItemID ?? 0
  line.value = {
    category: item?.ItemName ?? '',
    amount: item?.Amount ?? '',
    subcategory_id: item?.SubcategoryID ?? 0,
  }
}
async function changed() {
  mode.value = ''
  const id = detail.value?.BudgetID
  await reload()
  if (id && rows.value.some((b) => b.BudgetID === id)) await open(id)
  else detail.value = undefined
}
function save() {
  const id = detail.value?.BudgetID
  const header = { title: title.value, description: description.value }
  if (!id)
    void write(
      'post',
      'create',
      { ...header, fiscal_year_id: year.value, items: [line.value] },
      changed,
    )
  else if (mode.value === 'Edit budget') void write('put', 'update/' + id, header, changed)
  else if (itemId.value)
    void write('put', 'item/update/' + id + '/' + itemId.value, line.value, changed)
  else void write('post', 'item/add/' + id, line.value, changed)
}
async function decide(action: string, item?: Item) {
  const b = detail.value
  if (
    !b ||
    !(await confirm({
      title: action + (item ? ' item?' : ' budget?'),
      message: item?.ItemName ?? b.BudgetTitle,
      confirmLabel: action,
    }))
  )
    return
  if (item) await write('delete', 'item/delete/' + b.BudgetID + '/' + item.ItemID, {}, changed)
  else if (action === 'Submit') await write('put', 'submit/' + b.BudgetID, {}, changed)
  else
    await write(
      'post',
      'review/' + b.BudgetID,
      { action: action.toLowerCase(), remarks: remarks.value },
      changed,
    )
}
</script>
<template>
  <section class="ledger">
    <header>
      <div>
        <h1>Budgets</h1>
        <p>Prepare line items and track approval decisions.</p>
      </div>
      <ChButton
        v-if="active && can('budgets.create')"
        :disabled="saving"
        @click="edit('New budget')"
        >New budget</ChButton
      >
    </header>
    <ChCard>
      <div class="toolbar">
        <YearField v-model="year" :years="years" />
        <label
          >Status<select v-model="status">
            <option value="">All statuses</option>
            <option v-for="s in ['Draft', 'Submitted', 'Approved', 'Rejected']" :key="s">
              {{ s }}
            </option>
          </select></label
        >
      </div>
      <p v-if="busy">Loading budgets…</p>
      <p v-else-if="error" role="alert">{{ error }}</p>
      <template v-else-if="detail">
        <header>
          <h1>{{ detail.BudgetTitle }}</h1>
          <ChButton variant="outline" :disabled="saving" @click="detail = undefined"
            >All budgets</ChButton
          >
        </header>
        <p>{{ detail.BudgetSummary }}</p>
        <article>
          <span class="pill" :class="detail.BudgetStatus">{{ detail.BudgetStatus }}</span
          ><strong>Line total · {{ money(detail.TotalAmount) }}</strong>
        </article>
        <div v-if="active && detail.BudgetStatus === 'Draft'" class="actions">
          <template v-if="can('budgets.edit')">
            <ChButton variant="outline" @click="edit('Edit budget')">Edit budget</ChButton>
          </template>
          <ChButton v-if="can('budgets.add')" variant="outline" @click="edit('Add item')">Add item</ChButton>
          <ChButton
            v-if="can('budgets.submit')"
            :disabled="saving || !detail.items.length"
            @click="decide('Submit')"
            >Submit for approval</ChButton
          >
        </div>
        <h2>Line items</h2>
        <article v-for="item in detail.items" :key="item.ItemID">
          <div class="info">
            <strong>{{ item.ItemName }}</strong>
            <p>
              {{ categories.find((c) => c.id == item.SubcategoryID)?.label ?? item.CategoryType }}
            </p>
          </div>
          <strong>{{ money(item.Amount) }}</strong>
          <template v-if="active && detail.BudgetStatus === 'Draft'">
            <ChButton
              size="sm"
              variant="outline"
              :disabled="saving"
              v-if="can('budgets.edit')" @click="edit('Edit item', item)"
              >Edit</ChButton
            >
            <ChButton size="sm" variant="ghost" :disabled="saving" v-if="can('budgets.remove')" @click="decide('Remove', item)"
              >Remove</ChButton
            >
          </template>
        </article>
        <template v-if="active && detail.BudgetStatus === 'Submitted' && can('budgets.approve')">
          <label>Review comments<textarea v-model="remarks" maxlength="500" /></label>
          <article>
            <ChButton variant="danger" :disabled="saving" @click="decide('Reject')">Reject</ChButton
            ><ChButton :disabled="saving" @click="decide('Approve')">Approve</ChButton>
          </article>
        </template>
        <h2>Approval history</h2>
        <p v-if="!detail.history.length">No recorded decisions.</p>
        <article v-for="h in detail.history" :key="h.ApprovalID">
          <strong>{{ h.ApprovalStatus }}</strong>
          <div class="info">
            {{ h.Reviewer }} · {{ h.ApprovedAt }}
            <p>{{ h.ApprovalComments }}</p>
          </div>
        </article>
      </template>
      <template v-else>
        <p>{{ total }} {{ total === 1 ? 'budget' : 'budgets' }}</p>
        <article v-for="b in rows" :key="b.BudgetID">
          <strong class="info">{{ b.BudgetTitle }}</strong
          ><span class="pill" :class="b.BudgetStatus">{{ b.BudgetStatus }}</span>
          <strong>{{ money(b.TotalAmount) }}</strong
          ><ChButton variant="outline" size="sm" @click="open(b.BudgetID)">Details</ChButton>
        </article>
        <ChPagination :page="page" :page-size="limit" :total="total" @update:page="page = $event" />
      </template>
    </ChCard>
    <ChModal :open="!!mode" :title="mode" @close="!saving && (mode = '')">
      <form @submit.prevent="save">
        <template v-if="mode.includes('budget')">
          <label>Budget title<input v-model.trim="title" maxlength="300" required /></label>
          <label>Summary<textarea v-model="description" maxlength="2000" /></label>
        </template>
        <template v-if="mode !== 'Edit budget'">
          <h2 v-if="!detail">First line item</h2>
          <label
            >Category<select v-model="line.subcategory_id" required>
              <option :value="0" disabled>Choose category</option>
              <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.label }}</option>
            </select></label
          >
          <label>Item name<input v-model.trim="line.category" maxlength="200" required /></label>
          <label
            >Amount (GHS)<input v-model="line.amount" type="number" min=".01" step=".01" required
          /></label>
        </template>
        <ChButton
          type="submit"
          :disabled="saving || (mode !== 'Edit budget' && !line.subcategory_id)"
          >Save</ChButton
        >
      </form>
    </ChModal>
  </section>
</template>
<style scoped src="./ledger.css"></style>
