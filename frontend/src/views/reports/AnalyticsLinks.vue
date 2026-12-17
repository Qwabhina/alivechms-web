<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { getReport, type Kind } from '@/services/analytics'
import { useAuthStore } from '@/stores/auth.store'
import { ArrowRight } from '@lucide/vue'

const auth = useAuthStore()
const kinds: Kind[] = ['membership', 'attendance']
const allowed = kinds.filter((kind) => auth.hasPermission('reports.' + kind))
const summary = ref<Partial<Record<Kind, string>>>({})
onMounted(() => {
  for (const kind of allowed) {
    getReport(kind)
      .then(({ metrics }) => {
        summary.value[kind] =
          kind === 'membership'
            ? metrics['Active now'] + ' active · ' + metrics['New registrations'] + ' registrations'
            : metrics.Visits + ' visits · ' + metrics['Unique attendees'] + ' attendees'
      })
      .catch(() => {
        summary.value[kind] = 'Summary unavailable'
      })
  }
})
</script>
<template>
  <section v-if="allowed.length" aria-label="Reports" class="links">
    <RouterLink v-for="kind in allowed" :key="kind" :to="'/reports/' + kind">
      <span
        ><strong>{{ kind === 'membership' ? 'Membership' : 'Attendance' }} report</strong>
        {{ summary[kind] ?? 'Loading…'
        }}<small>All branches · Last 12 calendar months to date</small> </span
      ><ArrowRight :size="18" />
    </RouterLink>
  </section>
</template>
<style scoped>
.links {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 17rem), 1fr));
  gap: 1rem;
}
a {
  display: flex;
  justify-content: space-between;
  align-items: center;
  background: var(--ch-color-surface);
  color: var(--ch-color-text);
  border: 1px solid var(--ch-color-border);
  border-radius: 1rem;
  text-decoration: none;
  padding: 1rem;
  font-size: 0.9rem;
}
a:hover {
  border-color: var(--ch-color-primary);
}
strong,
small {
  display: block;
}
strong {
  font-size: 1rem;
  margin-bottom: 0.3rem;
}
small {
  color: var(--ch-color-text-muted);
  margin-top: 0.3rem;
}
</style>
