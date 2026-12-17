<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { ChCard, ChButton, ChPagination, confirm, useToast } from '@/design-system'
import { registry, change, failure, type Registry, type Row } from '@/services/operations'
const props = defineProps<{ event?: number; module?: string }>()
const emit = defineEmits<{ saved: [] }>()
const toast = useToast()
const selected = ref(0),
  data = ref<Registry>(),
  marks = ref<Record<number, string>>({})
const search = ref(''),
  filter = ref(''),
  error = ref(''),
  busy = ref(false),
  saving = ref(false),
  page = ref(1)
const changes = computed(() =>
  Object.entries(marks.value).map(([id, status]) => ({ member_id: Number(id), status })),
)
const rows = computed(() =>
  (data.value?.rows ?? []).filter(
    (r) =>
      (!filter.value || (r.Status || 'Unmarked') === filter.value) &&
      [r.MemberName, r.MbrUniqueID, r.BranchName]
        .join(' ')
        .toLowerCase()
        .includes(search.value.trim().toLowerCase()),
  ),
)
const current = computed(() => rows.value.slice((page.value - 1) * 20, page.value * 20))
const attended = computed(
  () => data.value?.rows.filter((r) => r.Status === 'Present' || r.Status === 'Late').length,
)
let seq = 0
async function load(id: number) {
  const request = ++seq
  busy.value = true
  error.value = ''
  try {
    const result = await registry('attendance', id)
    if (request !== seq) return
    if (!id && result.options.events?.length) {
      await load(Number(result.options.events[0]!.id))
      return
    }
    data.value = result
    selected.value = id
    marks.value = {}
    page.value = 1
  } catch (e) {
    if (request === seq) error.value = failure(e)
  } finally {
    if (request === seq) busy.value = false
  }
}
watch(
  () => props.event,
  (id) => void load(id || 0),
  { immediate: true },
)
watch([search, filter], () => (page.value = 1))
async function pick(e: Event) {
  const input = e.target as HTMLSelectElement
  const value = Number(input.value)
  input.value = String(selected.value)
  if (
    changes.value.length &&
    !(await confirm({
      title: 'Discard pending changes?',
      message: 'Changing events clears unsaved attendance.',
    }))
  )
    return
  search.value = filter.value = ''
  await load(value)
}
function mark(r: Row, status: string) {
  const id = Number(r.MbrID)
  if (!status || status === r.Status) delete marks.value[id]
  else marks.value[id] = status
}
function bulk() {
  for (const r of current.value) if (!r.Status && !marks.value[Number(r.MbrID)]) mark(r, 'Present')
}
async function save() {
  if (!changes.value.length || saving.value) return
  saving.value = true
  try {
    await change('attendance', 'record', selected.value, { marks: changes.value })
    toast.success('Attendance recorded.')
    await load(selected.value)
    emit('saved')
  } catch (e) {
    toast.error(failure(e))
  } finally {
    saving.value = false
  }
}
</script>
<template>
  <section class="workspace">
    <header>
      <div>
        <h1>Attendance</h1>
        <p>Record one or more marks. Blank entries remain unmarked.</p>
      </div>
    </header>
    <ChCard>
      <div class="tools">
        <label v-if="!event"
          >Event<select :value="selected" @change="pick" :disabled="busy || saving">
            <option v-for="o in data?.options.events" :key="o.id" :value="o.id">
              {{ o.label }}
            </option>
          </select></label
        >
        <label
          >Member<input type="search" v-model="search" placeholder="Name, number or branch"
        /></label>
        <label
          >Recorded status<select v-model="filter">
            <option value="">All</option>
            <option>Unmarked</option>
            <option>Present</option>
            <option>Late</option>
            <option>Absent</option>
          </select></label
        >
      </div>
      <p v-if="busy">Loading register…</p>
      <p v-else-if="error" role="alert">
        {{ error }} <ChButton @click="load(selected || event || 0)">Retry</ChButton>
      </p>
      <p v-else-if="!selected">No events available.</p>
      <template v-else-if="data">
        <header>
          <strong>{{ attended }} attended · {{ rows.length }} matching members</strong>
          <div v-if="data.actions.includes('record')" class="actions">
            <ChButton variant="outline" :disabled="saving" @click="bulk"
              >Mark unmarked on page present</ChButton
            >
            <ChButton variant="ghost" :disabled="saving || !changes.length" @click="marks = {}"
              >Reset</ChButton
            >
            <ChButton :disabled="saving || !changes.length" @click="save"
              >Save {{ changes.length }} changes</ChButton
            >
          </div>
        </header>
        <article v-for="r in current" :key="Number(r.MbrID)">
          <div class="info">
            <strong>{{ r.MemberName }}</strong>
            <p>{{ r.MbrUniqueID }} · {{ r.BranchName }}</p>
          </div>
          <span class="tag">{{ r.Status || 'Unmarked' }}</span>
          <label v-if="data.actions.includes('record')"
            >Change mark
            <select
              :aria-label="'Mark for ' + r.MemberName"
              :disabled="saving"
              :value="marks[Number(r.MbrID)] || ''"
              @change="mark(r, ($event.target as HTMLSelectElement).value)"
            >
              <option value="">No change</option>
              <option
                v-for="s in ['Present', 'Late', 'Absent'].filter((x) => x !== r.Status)"
                :key="s"
              >
                {{ s }}
              </option>
            </select></label
          >
        </article>
        <ChPagination
          :page="page"
          :page-size="20"
          :total="rows.length"
          @update:page="page = $event"
        />
      </template>
    </ChCard>
  </section>
</template>
<style scoped src="./operations.css"></style>
