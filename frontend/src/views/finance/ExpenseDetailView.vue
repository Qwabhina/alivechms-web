<script setup lang="ts">
import { ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ChButton, ChCard, confirm } from '@/design-system'
import { useLedger, money, read, failure, type ExpenseRow } from './ledger'

const route = useRoute(),
  router = useRouter()
const { can, write, saving, years, error } = useLedger('expense')
const item = ref<ExpenseRow>(),
  remarks = ref('')
watch(
  () => route.params.id,
  async (id) => {
    try {
      item.value = await read<ExpenseRow>('expense/view/' + id)
    } catch (e) {
      error.value = failure(e)
    }
  },
  { immediate: true },
)
function back() {
  void router.push({
    name: route.query.queue ? 'expense-approvals' : 'expenses',
    query: { year: item.value?.FiscalYearID },
  })
}
async function decide(action: string) {
  if (
    !item.value ||
    !(await confirm({
      title: action + ' expense?',
      message: item.value.ExpenseTitle + ' · ' + money(item.value.ExpenseAmount),
    }))
  )
    return
  const remove = action === 'Delete'
  await write(
    remove ? 'delete' : 'post',
    (remove ? 'delete' : 'review') + '/' + item.value.ExpenseID,
    { action: action.toLowerCase(), remarks: remarks.value },
    back,
  )
}
</script>
<template>
  <section class="ledger">
    <header>
      <h1>Expense details</h1>
      <ChButton variant="outline" @click="back"
        >Back to {{ route.query.queue ? 'approvals' : 'expenses' }}</ChButton
      >
    </header>
    <p v-if="error" role="alert">{{ error }}</p>
    <ChCard v-else-if="item">
      <header>
        <h1>{{ item.ExpenseTitle }}</h1>
        <span class="pill" :class="item.ExpenseStatus">{{ item.ExpenseStatus }}</span>
      </header>
      <p>{{ item.FiscalYearName }} · {{ item.CategoryName }} · {{ item.ExpenseDate }}</p>
      <h2>{{ money(item.ExpenseAmount) }} requested by {{ item.RequesterName }}</h2>
      <p>{{ item.ExpensePurpose }}</p>
      <p v-if="item.ApprovedAt">
        Reviewed by {{ item.ApproverName }} · {{ item.ApprovedAt }} · {{ item.ApprovalRemarks }}
      </p>
      <p v-if="item.ProofFile">Receipt · {{ item.ProofFile }}</p>
      <template
        v-if="
          item.ExpenseStatus === 'Pending' &&
          years.some((y) => y.FiscalYearID == item?.FiscalYearID && y.Status === 'Active')
        "
      >
        <h2>Pending request</h2>
        <label v-if="can('expenses.approve')"
          >Review comments<textarea v-model="remarks" maxlength="500" />
        </label>
        <article>
          <ChButton
            v-if="can('expenses.edit')"
            variant="outline"
            :disabled="saving"
            @click="
              router.push({
                name: 'expenses-edit',
                params: { id: item.ExpenseID },
                query: route.query,
              })
            "
            >Edit</ChButton
          >
          <ChButton
            v-if="can('expenses.delete')"
            variant="ghost"
            :disabled="saving"
            @click="decide('Delete')"
            >Delete</ChButton
          >
          <template v-if="can('expenses.approve')">
            <ChButton variant="danger" :disabled="saving" @click="decide('Reject')"
              >Reject</ChButton
            >
            <ChButton :disabled="saving" @click="decide('Approve')">Approve</ChButton>
          </template>
        </article>
      </template>
    </ChCard>
  </section>
</template>
<style scoped src="./ledger.css"></style>
