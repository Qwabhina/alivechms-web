<script setup lang="ts">
/**
 * DashboardView — Live overview of key church metrics.
 * Fetches data from the dashboard API on mount and renders:
 *   - 4 stat cards (members, new members, net balance, upcoming events)
 *   - Recent members list with avatar rows and profile navigation
 *   - Finance overview mini-stats (income, expenses, net balance)
 */

import { reportGrants } from '@/router/financialReports'
import AnalyticsLinks from '@/views/reports/AnalyticsLinks.vue'
import { useAuthStore } from '@/stores/auth.store'
import { useRouter } from 'vue-router'
import { dashboardService } from '@/services/dashboard.service'
import { useToast } from '@/design-system'
import type { DashboardOverview } from '@/types/operations'
import { Users, Wallet, TrendingUp, CalendarDays, ArrowRight, DollarSign } from '@lucide/vue'
import { normalizeProfileImage } from '@/utils/image'

// ── Router & Toast ────────────────────────────────────────────────────────────
const router = useRouter()
const auth = useAuthStore()
const today = new Intl.DateTimeFormat('en-GB', {
  weekday: 'long', day: 'numeric', month: 'long', year: 'numeric',
}).format(new Date())
const toast = useToast()

// ── State ─────────────────────────────────────────────────────────────────────
const isLoading = ref(true)
const overview = ref<DashboardOverview | null>(null)
const errorMessage = ref<string | null>(null)

// ── Helpers ───────────────────────────────────────────────────────────────────

/** Format a number as Ghanaian Cedi currency string. e.g. "GH₵ 24,500.00" */
function formatCurrency(amount: number): string {
  return (
    'GH₵ ' +
    amount.toLocaleString('en-GH', {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    })
  )
}

/** Format an ISO date string to a human-readable date. e.g. "12 Jan 2024" */
function formatDate(dateStr: string): string {
  return new Date(dateStr).toLocaleDateString('en-GB', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
  })
}

// ── Computed ──────────────────────────────────────────────────────────────────

/** Net balance card variant — green when ≥ 0, red when negative. */
const netBalanceVariant = computed<'success' | 'danger'>(() =>
  (overview.value?.finance.net_balance ?? 0) >= 0 ? 'success' : 'danger',
)

/** Net balance icon background class, used in the finance overview card. */
const netBalanceIconClass = computed(() =>
  netBalanceVariant.value === 'success'
    ? 'finance-stat__icon--income'
    : 'finance-stat__icon--expense',
)

/** Net balance value class for coloured text in the finance overview card. */
const netBalanceValueClass = computed(() =>
  netBalanceVariant.value === 'success'
    ? 'finance-stat__value--income'
    : 'finance-stat__value--expense',
)

/** The first 5 entries of recent_members (API returns them newest-first). */
const recentMembers = computed(() => overview.value?.recent_members.slice(0, 5) ?? [])

// ── Data fetch ────────────────────────────────────────────────────────────────

onMounted(async () => {
  try {
    const response = await dashboardService.getOverview()
    overview.value = response.data.data ?? null
  } catch (err: unknown) {
    const message =
      err instanceof Error ? err.message : 'Failed to load dashboard data. Please try again.'
    errorMessage.value = message
    toast.error(message, { title: 'Dashboard Error' })
  } finally {
    isLoading.value = false
  }
})
</script>

<template>
  <div class="dashboard">
    <header class="welcome">
      <div class="welcome__copy">
        <p class="welcome__date">{{ today }}</p>
        <h1>Welcome back<span v-if="auth.user?.MbrFirstName">, {{ auth.user.MbrFirstName }}</span></h1>
        <p>Your church at a glance.</p>
      </div>
      <svg class="welcome__art" viewBox="0 0 340 146" fill="none" aria-hidden="true">
        <circle cx="229" cy="91" r="77" stroke="#abaaff" stroke-opacity=".22"/>
        <circle cx="229" cy="91" r="65" stroke="#abaaff" stroke-opacity=".28"/>
        <circle cx="229" cy="91" r="54" fill="#ffda80"/>
        <path d="M0 146Q47 88 117 107T253 104Q296 81 340 78V146Z" fill="#4844ac"/>
        <path d="M44 146Q115 100 198 119T340 97V146Z" fill="#312e94"/>
        <path d="M169 130V83L195 60L223 83V130Z" fill="#e4e2ff"/>
        <path d="M223 83L195 60H253L282 83Z" fill="#7774d4"/>
        <path d="M223 83H282V130H223Z" fill="#a5a4ec"/>
        <path d="M179 124V69L195 51L211 69V124Z" fill="#fff9ed"/>
        <path d="M176 69L195 32L214 69L195 54Z" fill="#161467"/>
        <path d="M195 35V17M188 23H202" stroke="#ffda80" stroke-width="3" stroke-linecap="round"/>
        <circle cx="195" cy="73" r="6" fill="#7774d4"/>
        <path d="M186 128V102Q186 94 195 90Q204 94 204 102V128Z" fill="#302d8f"/>
        <path v-for="x in [233, 250, 267]" :key="x" :transform="'translate(' + x + ' 0)'"
          d="M0 111V98Q0 94 4 92Q8 94 8 98V111Z" fill="#433fa2"/>
        <path d="M142 129L152 73L162 129M283 130L296 64L307 130M302 129L313 85L324 129" fill="#161467"/>
        <path d="M90 146Q142 117 200 123Q262 129 340 107V146Z" fill="#191573"/>
        <path d="M115 48q7 -2 12 4q3 -8 10 -8M135 34q5 -1 9 3q2 -5 7 -5" stroke="#d1d0ff" stroke-width="2" stroke-linecap="round"/>
      </svg>
    </header>
    <!-- ── Error alert ────────────────────────────────────────────────── -->
    <Transition name="alert-fade">
      <ChAlert
        v-if="errorMessage"
        variant="danger"
        title="Unable to load dashboard"
        dismissible
        @dismiss="errorMessage = null"
      >
        {{ errorMessage }}
      </ChAlert>
    </Transition>

    <!-- ── Stat cards ─────────────────────────────────────────────────── -->
    <div class="stat-grid">
      <!-- Total Members -->
      <ChStatCard
        label="Total Members"
        :value="overview?.members.total ?? '—'"
        :loading="isLoading"
        variant="primary"
      >
        <template #icon>
          <Users :size="20" />
        </template>
      </ChStatCard>

      <!-- New This Month -->
      <ChStatCard
        label="New This Month"
        :value="overview?.members.new_this_month ?? '—'"
        :loading="isLoading"
        variant="info"
      >
        <template #icon>
          <TrendingUp :size="20" />
        </template>
      </ChStatCard>

      <!-- Net Balance — variant flips based on sign -->
      <ChStatCard
        label="Net Balance"
        :value="overview ? formatCurrency(overview.finance.net_balance) : '—'"
        :loading="isLoading"
        :variant="netBalanceVariant"
      >
        <template #icon>
          <Wallet :size="20" />
        </template>
      </ChStatCard>

      <!-- Upcoming Events -->
      <ChStatCard
        label="Upcoming Events"
        :value="overview?.events.upcoming ?? '—'"
        :loading="isLoading"
        variant="warning"
      >
        <template #icon>
          <CalendarDays :size="20" />
        </template>
      </ChStatCard>
    </div>

    <AnalyticsLinks />

    <!-- ── Bottom grid: Recent Members + Finance Overview ─────────────── -->
    <div class="bottom-grid">
      <!-- Recent Members ──────────────────────────────────────────────── -->
      <ChCard shadow="sm">
        <template #header>
          <span class="card-title">Recent Members</span>
          <ChButton variant="ghost" size="sm" @click="router.push('/members/directory')"> View all </ChButton>
        </template>

        <!-- Loading: centered spinner -->
        <div v-if="isLoading" class="card-spinner" aria-busy="true">
          <ChSpinner size="md" label="Loading members…" />
        </div>

        <!-- Empty state -->
        <div v-else-if="recentMembers.length === 0" class="empty-state" role="status">
          <Users :size="36" class="empty-state__icon" aria-hidden="true" />
          <p class="empty-state__text">No members found.</p>
          <ChButton variant="outline" size="sm" @click="router.push('/members/create')">
            Add first member
          </ChButton>
        </div>

        <!-- Member rows -->
        <ul v-else class="recent-list" role="list">
          <li v-for="member in recentMembers" :key="member.MbrID" class="recent-row">
            <!-- Avatar -->
            <ChAvatar
              :name="`${member.MbrFirstName} ${member.MbrFamilyName}`"
              :src="normalizeProfileImage(member.MbrProfilePicture)"
              size="sm"
            />

            <!-- Name + date -->
            <div class="recent-row__info">
              <span class="recent-row__name">
                {{ member.MbrFirstName }} {{ member.MbrFamilyName }}
              </span>
              <span class="recent-row__date">
                Joined {{ formatDate(member.MbrRegistrationDate) }}
              </span>
            </div>

            <!-- Navigate to member detail -->
            <ChButton
              variant="ghost"
              size="sm"
              icon-only
              :aria-label="`View ${member.MbrFirstName} ${member.MbrFamilyName}'s profile`"
              @click="router.push(`/members/${member.MbrID}`)"
            >
              <ArrowRight :size="16" />
            </ChButton>
          </li>
        </ul>
      </ChCard>

      <!-- Finance Overview ────────────────────────────────────────────── -->
      <ChCard shadow="sm">
        <template #header>
          <span class="card-title">Finance Overview</span>
          <ChButton v-if="reportGrants.some(key => auth.hasPermission(key))" variant="ghost" size="sm" @click="router.push('/reports/finance')">
              Financial reports
            </ChButton>
            <ChButton v-else-if="auth.hasPermission('finances.view')" variant="ghost" size="sm" @click="router.push('/finance/contributions')">
            View contributions
          </ChButton>
        </template>

        <!-- Loading: centered spinner -->
        <div v-if="isLoading" class="card-spinner" aria-busy="true">
          <ChSpinner size="md" label="Loading finance data…" />
        </div>

        <!-- Finance stats -->
        <div v-else class="finance-stats">
          <!-- Total Income -->
          <div class="finance-stat">
            <div class="finance-stat__icon finance-stat__icon--income" aria-hidden="true">
              <DollarSign :size="18" />
            </div>
            <div class="finance-stat__content">
              <span class="finance-stat__label">Total Income</span>
              <span class="finance-stat__value finance-stat__value--income">
                {{ overview ? formatCurrency(overview.finance.total_income) : '—' }}
              </span>
            </div>
          </div>

          <div class="finance-divider" role="separator" />

          <!-- Total Expenses -->
          <div class="finance-stat">
            <div class="finance-stat__icon finance-stat__icon--expense" aria-hidden="true">
              <DollarSign :size="18" />
            </div>
            <div class="finance-stat__content">
              <span class="finance-stat__label">Total Expenses</span>
              <span class="finance-stat__value finance-stat__value--expense">
                {{ overview ? formatCurrency(overview.finance.total_expenses) : '—' }}
              </span>
            </div>
          </div>

          <div class="finance-divider" role="separator" />

          <!-- Net Balance — dynamically coloured -->
          <div class="finance-stat">
            <div class="finance-stat__icon" :class="netBalanceIconClass" aria-hidden="true">
              <Wallet :size="18" />
            </div>
            <div class="finance-stat__content">
              <span class="finance-stat__label">Net Balance</span>
              <span class="finance-stat__value" :class="netBalanceValueClass">
                {{ overview ? formatCurrency(overview.finance.net_balance) : '—' }}
              </span>
            </div>
          </div>
        </div>
      </ChCard>
    </div>
  </div>
</template>

<style scoped>
/* ── Root ─────────────────────────────────────────────────────────────────── */
.dashboard {
  display: flex;
  flex-direction: column;
  gap: var(--ch-space-6);
  width: 100%;
  max-width: 1240px;
  margin-inline: auto;
}

.welcome {
  position: relative;
  isolation: isolate;
  overflow: hidden;
  padding: 1.5rem clamp(1.25rem, 3vw, 2rem);
  border-radius: var(--ch-radius-xl);
  color: #e2e1f7;
  background: linear-gradient(112deg, #020066, #302b97);
  font-size: var(--ch-text-sm);
}
.welcome__copy { max-width: 68%; overflow-wrap: anywhere; }
.welcome p { margin: 0; color: inherit; }
.welcome .welcome__date {
  color: #ffda80;
  font-size: 0.6875rem;
  text-transform: uppercase;
  font-weight: 700;
  letter-spacing: .12em;
}
.welcome h1 {
  color: white;
  margin: .4rem 0 .25rem;
  font-size: clamp(1.375rem, 2.4vw, 1.75rem);
  font-weight: 700;
}
.welcome__art {
  position: absolute;
  bottom: 0;
  right: 0;
  z-index: -1;
  width: min(39%, 21.25rem);
}
@media (max-width: 560px) {
  .welcome__copy { max-width: 100%; }
  .welcome h1 { max-width: 80%; }
  .welcome__art { width: 10.5rem; right: -.75rem; }
  .welcome__copy > p:last-child { max-width: 62%; }
}

/* ── Alert transition ─────────────────────────────────────────────────────── */
.alert-fade-enter-active,
.alert-fade-leave-active {
  transition:
    opacity var(--ch-duration-fast) var(--ch-ease-out),
    transform var(--ch-duration-fast) var(--ch-ease-out);
}

.alert-fade-enter-from,
.alert-fade-leave-to {
  opacity: 0;
  transform: translateY(-6px);
}

/* ── Stat cards grid ──────────────────────────────────────────────────────── */
.stat-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: var(--ch-space-4);
}
@media (max-width: 1140px) {
  .stat-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 560px) {
  .stat-grid { gap: var(--ch-space-3); }
  .dashboard { gap: var(--ch-space-4); }
  .stat-grid :deep(.ch-stat-card) { padding: var(--ch-space-3); }
  .stat-grid :deep(.ch-stat-card__value) { font-size: 1.125rem; overflow-wrap: anywhere; }
}


/* ── Bottom two-column grid ───────────────────────────────────────────────── */
.bottom-grid {
  display: grid;
  grid-template-columns: minmax(0, 3fr) minmax(0, 2fr);
  gap: var(--ch-space-5);
  align-items: start;
}

@media (max-width: 945px) {
  .bottom-grid {
    grid-template-columns: 1fr;
  }
}

/* ── Shared card header typography ───────────────────────────────────────── */
.card-title {
  font-size: var(--ch-text-base);
  font-weight: var(--ch-font-semibold);
  color: var(--ch-color-text);
}

/* ── Spinner centering wrapper (used in both cards) ───────────────────────── */
.card-spinner {
  display: flex;
  align-items: center;
  justify-content: center;
  padding: var(--ch-space-10) var(--ch-space-5);
}

/* ── Empty state ──────────────────────────────────────────────────────────── */
.empty-state {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: var(--ch-space-3);
  padding: var(--ch-space-8) var(--ch-space-5);
  text-align: center;
}

.empty-state__icon {
  color: var(--ch-color-text-subtle);
  opacity: 0.5;
}

.empty-state__text {
  font-size: var(--ch-text-sm);
  color: var(--ch-color-text-muted);
  margin: 0;
}

/* ── Recent members list ──────────────────────────────────────────────────── */
.recent-list {
  display: flex;
  flex-direction: column;
  list-style: none;
  margin: 0;
  padding: 0;
}

.recent-row {
  display: flex;
  align-items: center;
  gap: var(--ch-space-3);
  padding: var(--ch-space-3) 0;
  border-bottom: 1px solid var(--ch-color-border);
  transition: background-color var(--ch-duration-fast) var(--ch-ease-out);
}

.recent-row:first-child {
  padding-top: 0;
}

.recent-row:last-child {
  border-bottom: none;
  padding-bottom: 0;
}

.recent-row__info {
  flex: 1;
  display: flex;
  flex-direction: column;
  gap: var(--ch-space-0_5);
  min-width: 0; /* allow text truncation in narrow containers */
}

.recent-row__name {
  font-size: var(--ch-text-sm);
  font-weight: var(--ch-font-medium);
  color: var(--ch-color-text);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.recent-row__date {
  font-size: var(--ch-text-xs);
  color: var(--ch-color-text-muted);
}

/* ── Finance stats ────────────────────────────────────────────────────────── */
.finance-stats {
  display: flex;
  flex-direction: column;
}

.finance-stat {
  display: flex;
  align-items: center;
  gap: var(--ch-space-4);
  padding: var(--ch-space-4) 0;
}

.finance-stat:first-child {
  padding-top: 0;
}

.finance-stat:last-child {
  padding-bottom: 0;
}

.finance-divider {
  height: 1px;
  background-color: var(--ch-color-border);
  flex-shrink: 0;
}

/* Icon circle */
.finance-stat__icon {
  width: 40px;
  height: 40px;
  border-radius: var(--ch-radius-sm);
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.finance-stat__icon--income {
  background-color: var(--ch-color-success-bg);
  color: var(--ch-color-success);
}

.finance-stat__icon--expense {
  background-color: var(--ch-color-danger-bg);
  color: var(--ch-color-danger);
}

/* Stat text content */
.finance-stat__content {
  display: flex;
  flex-direction: column;
  gap: var(--ch-space-0_5);
  min-width: 0;
}

.finance-stat__label {
  font-size: var(--ch-text-xs);
  font-weight: var(--ch-font-medium);
  color: var(--ch-color-text-muted);
  text-transform: uppercase;
  letter-spacing: var(--ch-tracking-wide);
}

.finance-stat__value {
  font-family: var(--ch-font-display);
  font-size: var(--ch-text-xl);
  font-weight: var(--ch-font-semibold);
  color: var(--ch-color-text);
  line-height: var(--ch-leading-tight);
}

.finance-stat__value--income {
  color: var(--ch-color-success);
}

.finance-stat__value--expense {
  color: var(--ch-color-danger);
}
</style>
