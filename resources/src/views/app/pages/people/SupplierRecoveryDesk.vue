<template>
  <div class="main-content">
    <!-- Header Banner -->
    <div class="srd-header mb-3">
      <div class="row align-items-center">
        <div class="col-lg-7 col-md-7 mb-2 mb-md-0">
          <h2 class="mb-1 text-white font-weight-bold" style="font-size: 1.45rem;">
            Supplier Recovery &amp; Payable Desk
          </h2>
          <p class="mb-0" style="color: rgba(255, 255, 255, 0.88); font-size: 0.9rem;">
            Track supplier payables, overdue &amp; upcoming purchase bills, pending returns, and payment commitments
          </p>
        </div>
        <div class="col-lg-5 col-md-5">
          <div class="d-flex align-items-center justify-content-md-end flex-wrap" style="gap: 10px;">
            <div style="min-width: 230px;">
              <v-select
                v-model="warehouse_id"
                :reduce="option => option.value"
                :options="warehouseOptions"
                :clearable="warehouses.length > 1"
                placeholder="All Warehouses"
                class="srd-warehouse-select"
                @input="onWarehouseChange"
              />
            </div>
            <b-button
              size="sm"
              style="background: #ffffff; color: #1e293b; border: 1px solid #cbd5e1; font-weight: 600;"
              @click="refreshCurrentTab"
            >
              <lucide-icon name="refresh-cw" class="mr-1" />
              Refresh
            </b-button>
          </div>
        </div>
      </div>
    </div>

    <!-- Unified Module Tabs: Payable Desk | Entries -->
    <div class="srd-main-tabs mb-3">
      <button
        type="button"
        :class="['srd-main-tab-btn', { active: activeTab === 'desk' }]"
        @click="switchTab('desk')"
      >
        <lucide-icon name="receipt" class="mr-2" />
        Payable &amp; Follow-Up Desk
        <span v-if="counts.overdue > 0" class="badge badge-danger ml-2">{{ counts.overdue }}</span>
      </button>
      <button
        type="button"
        :class="['srd-main-tab-btn', { active: activeTab === 'entries' }]"
        @click="switchTab('entries')"
      >
        <lucide-icon name="list" class="mr-2" />
        Bills &amp; Payment Entries
      </button>
    </div>

    <!-- TAB 1: PAYABLE & FOLLOW-UP DESK -->
    <template v-if="activeTab === 'desk'">
      <!-- 5 KPI Cards -->
      <div class="srd-kpi-grid mb-4">
        <div class="srd-kpi-card srd-kpi-clickable" @click="switchQueue('all')">
          <div class="srd-kpi-icon" style="background: #0f766e;">
            <lucide-icon name="wallet" />
          </div>
          <div class="srd-kpi-body">
            <div class="srd-kpi-label">Total Payable to Suppliers</div>
            <div class="srd-kpi-value">{{ currency }} {{ formatMoney(kpis.total_payable) }}</div>
            <div class="srd-kpi-sub">
              {{ counts.all }} supplier(s) · Bills:
              <strong>{{ currency }} {{ formatMoney(kpis.invoice_payable) }}</strong>
              <span v-if="kpis.opening_balance_total > 0">
                · OB: <strong>{{ currency }} {{ formatMoney(kpis.opening_balance_total) }}</strong>
              </span>
            </div>
          </div>
        </div>

        <div class="srd-kpi-card srd-kpi-clickable" @click="switchQueue('overdue')">
          <div class="srd-kpi-icon" style="background: #dc2626;">
            <lucide-icon name="alert-triangle" />
          </div>
          <div class="srd-kpi-body">
            <div class="srd-kpi-label">Overdue — Pay / Contact Now</div>
            <div class="srd-kpi-value text-danger">{{ currency }} {{ formatMoney(kpis.overdue_amount) }}</div>
            <div class="srd-kpi-sub">
              <strong>{{ counts.overdue }}</strong> supplier(s) past due date
            </div>
          </div>
        </div>

        <div class="srd-kpi-card srd-kpi-clickable" @click="switchQueue('due_today')">
          <div class="srd-kpi-icon" style="background: #f59e0b;">
            <lucide-icon name="clock" />
          </div>
          <div class="srd-kpi-body">
            <div class="srd-kpi-label">Due Today</div>
            <div class="srd-kpi-value" style="color: #b45309;">
              {{ currency }} {{ formatMoney(kpis.due_today_amount) }}
            </div>
            <div class="srd-kpi-sub">
              <strong>{{ counts.due_today }}</strong> supplier(s) due today
            </div>
          </div>
        </div>

        <div class="srd-kpi-card srd-kpi-clickable" @click="switchQueue('due_soon')">
          <div class="srd-kpi-icon" style="background: #0284c7;">
            <lucide-icon name="calendar" />
          </div>
          <div class="srd-kpi-body">
            <div class="srd-kpi-label">Due in 2 Days</div>
            <div class="srd-kpi-value" style="color: #0369a1;">
              {{ currency }} {{ formatMoney(kpis.due_soon_amount) }}
            </div>
            <div class="srd-kpi-sub">
              <strong>{{ counts.due_soon }}</strong> supplier(s) due in next 2 days
            </div>
          </div>
        </div>

        <div class="srd-kpi-card">
          <div class="srd-kpi-icon" style="background: #2563eb;">
            <lucide-icon name="check-circle" />
          </div>
          <div class="srd-kpi-body">
            <div class="srd-kpi-label">Paid to Suppliers (Today / Month)</div>
            <div class="srd-kpi-value text-primary">{{ currency }} {{ formatMoney(kpis.paid_today) }}</div>
            <div class="srd-kpi-sub">
              This Month: <strong>{{ currency }} {{ formatMoney(kpis.paid_this_month) }}</strong> ·
              Follow-Ups Today: <strong>{{ kpis.followups_today }}</strong>
            </div>
          </div>
        </div>
      </div>

      <!-- Queue Tabs & Table -->
      <b-card class="shadow-sm border-0">
        <div class="d-flex flex-wrap align-items-center justify-content-between mb-3" style="gap: 10px;">
          <div class="d-flex flex-wrap" style="gap: 6px;">
            <button
              type="button"
              :class="['srd-queue-btn', { active: queue === 'overdue' }]"
              @click="switchQueue('overdue')"
            >
              Overdue (Pay/Call Now)
              <span class="badge badge-danger ml-1">{{ counts.overdue }}</span>
            </button>
            <button
              type="button"
              :class="['srd-queue-btn', { active: queue === 'due_today' }]"
              @click="switchQueue('due_today')"
            >
              Due Today
              <span class="badge badge-warning ml-1">{{ counts.due_today }}</span>
            </button>
            <button
              type="button"
              :class="['srd-queue-btn', { active: queue === 'due_soon' }]"
              @click="switchQueue('due_soon')"
            >
              Due in 2 Days
              <span class="badge badge-info ml-1">{{ counts.due_soon }}</span>
            </button>
            <button
              type="button"
              :class="['srd-queue-btn', { active: queue === 'scheduled_today' }]"
              @click="switchQueue('scheduled_today')"
            >
              Scheduled / Follow-Up Today
              <span class="badge badge-primary ml-1">{{ counts.scheduled_today }}</span>
            </button>
            <button
              type="button"
              :class="['srd-queue-btn', { active: queue === 'all' }]"
              @click="switchQueue('all')"
            >
              All Payable
              <span class="badge badge-secondary ml-1">{{ counts.all }}</span>
            </button>
          </div>

          <div class="d-flex flex-wrap align-items-center" style="gap: 8px;">
            <b-form-input
              v-model="search"
              size="sm"
              placeholder="Search supplier, phone, code..."
              style="width: 230px;"
              @input="onSearchInput"
            />
            <b-form-select
              v-model="perPage"
              size="sm"
              :options="[
                { value: 10, text: 'Show 10' },
                { value: 25, text: 'Show 25' },
                { value: 50, text: 'Show 50' },
                { value: 100, text: 'Show 100' }
              ]"
              style="width: 110px;"
              @change="fetchDesk(1)"
            />
          </div>
        </div>

        <div v-if="loading" class="text-center py-5 text-muted">
          <div class="spinner spinner-primary mr-2"></div>
          Loading supplier payable queue...
        </div>

        <div v-else class="table-responsive">
          <table class="table table-hover table-bordered table-sm mb-0 align-middle">
            <thead style="background: #f8f9fc; color: #1f2937;">
              <tr>
                <th>Status</th>
                <th>Supplier &amp; Contact</th>
                <th class="text-right">Total Billed</th>
                <th class="text-right">Paid</th>
                <th class="text-right">Remaining Payable</th>
                <th class="text-right">Overdue / Due</th>
                <th>Last Follow-Up / Commitment</th>
                <th class="text-center" style="width: 220px;">Actions</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="!items.length">
                <td colspan="8" class="text-center text-muted py-4">
                  No suppliers in this queue.
                </td>
              </tr>
              <tr v-for="s in items" :key="s.id">
                <td class="text-nowrap">
                  <span v-if="s.priority === 'overdue'" class="badge badge-danger px-2 py-1">
                    OVERDUE {{ s.days_overdue }}d
                  </span>
                  <span v-else-if="s.priority === 'due_today'" class="badge badge-warning px-2 py-1">
                    DUE TODAY
                  </span>
                  <span v-else-if="s.priority === 'due_soon'" class="badge badge-info px-2 py-1">
                    DUE SOON
                  </span>
                  <span v-else-if="s.priority === 'scheduled_today'" class="badge badge-primary px-2 py-1">
                    SCHEDULED
                  </span>
                  <span v-else class="badge badge-secondary px-2 py-1">
                    PAYABLE
                  </span>
                  <div class="small text-muted mt-1" v-if="s.next_due_date">
                    Due: {{ s.next_due_date }}
                  </div>
                  <div v-if="s.pending_rma_units > 0" class="mt-1">
                    <span class="srd-rma-pill">Pending RMA: {{ s.pending_rma_units }}</span>
                  </div>
                </td>

                <td>
                  <div class="font-weight-bold" style="color: #0f766e;">{{ s.name }}</div>
                  <div class="small text-muted">
                    <span v-if="s.code">{{ s.code }}</span>
                    <span v-if="s.city"> · {{ s.city }}</span>
                    <span> · {{ s.unpaid_bills_count }} unpaid bill(s)</span>
                    <span v-if="s.credit_days"> · {{ s.credit_days }}d terms</span>
                  </div>
                  <div class="small mt-1" v-if="s.phone">
                    <a :href="'tel:' + s.phone" class="font-weight-bold text-dark mr-2">
                      {{ s.phone }}
                    </a>
                    <a
                      :href="whatsappUrl(s)"
                      target="_blank"
                      rel="noopener noreferrer"
                      class="badge badge-success"
                    >
                      WhatsApp
                    </a>
                  </div>
                </td>

                <td class="text-right small">{{ formatMoney(s.total_billed) }}</td>
                <td class="text-right small font-weight-bold text-success">{{ formatMoney(s.total_paid) }}</td>
                <td class="text-right font-weight-bold" style="color: #111827;">
                  <div>{{ currency }} {{ formatMoney(s.remaining_payable) }}</div>
                  <div v-if="s.opening_balance > 0" class="small font-weight-normal text-muted" style="font-size: 0.74rem;">
                    Bills: {{ formatMoney(s.invoice_payable) }} · OB: {{ formatMoney(s.opening_balance) }}
                  </div>
                </td>
                <td class="text-right small">
                  <div v-if="s.overdue_amount > 0" class="font-weight-bold text-danger">
                    Overdue: {{ formatMoney(s.overdue_amount) }}
                  </div>
                  <div v-if="s.due_today_amount > 0" class="font-weight-bold" style="color: #b45309;">
                    Today: {{ formatMoney(s.due_today_amount) }}
                  </div>
                  <div v-if="s.due_soon_amount > 0" class="text-info">
                    Next 2d: {{ formatMoney(s.due_soon_amount) }}
                  </div>
                  <span v-if="!s.overdue_amount && !s.due_today_amount && !s.due_soon_amount" class="text-muted">-</span>
                </td>

                <td class="small" style="max-width: 240px;">
                  <template v-if="s.last_followup">
                    <div>
                      <span class="srd-outcome-pill mr-1">{{ outcomeLabel(s.last_followup.outcome) }}</span>
                      <span class="text-muted">via {{ s.last_followup.contact_method }}</span>
                    </div>
                    <div v-if="s.last_followup.scheduled_date" class="text-primary mt-1">
                      Scheduled: {{ s.last_followup.scheduled_date }}
                      <span v-if="s.last_followup.scheduled_amount">
                        ({{ currency }} {{ formatMoney(s.last_followup.scheduled_amount) }})
                      </span>
                    </div>
                    <div v-if="s.last_followup.next_follow_up_date" class="text-muted">
                      Next follow-up: <strong>{{ s.last_followup.next_follow_up_date }}</strong>
                    </div>
                    <div v-if="s.last_followup.notes" class="text-muted text-truncate" :title="s.last_followup.notes">
                      {{ s.last_followup.notes }}
                    </div>
                  </template>
                  <span v-else class="text-muted">No follow-up logged yet</span>
                </td>

                <td class="text-center text-nowrap">
                  <b-button
                    size="sm"
                    variant="primary"
                    class="mr-1 py-1 px-2"
                    @click="openFollowupModal(s)"
                  >
                    Log Follow-Up
                  </b-button>
                  <router-link
                    :to="'/app/reports/detail_supplier/' + s.id"
                    class="btn btn-outline-secondary btn-sm py-1 px-2"
                  >
                    Ledger
                  </router-link>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Centered Pagination -->
        <div
          v-if="meta.total > 0"
          class="d-flex flex-wrap align-items-center justify-content-between mt-3"
          style="gap: 10px;"
        >
          <div class="small text-muted">
            Page {{ meta.current_page }} of {{ meta.last_page }} ({{ meta.total }} supplier(s))
          </div>
          <div class="mx-auto">
            <b-pagination
              v-model="meta.current_page"
              :total-rows="meta.total"
              :per-page="meta.per_page"
              size="sm"
              class="mb-0"
              @change="fetchDesk"
            />
          </div>
          <div style="width: 140px;" class="d-none d-md-block"></div>
        </div>
      </b-card>
    </template>

    <!-- TAB 2: BILLS & PAYMENT ENTRIES -->
    <template v-else>
      <b-card class="shadow-sm border-0">
        <div class="d-flex flex-wrap align-items-center justify-content-between mb-3" style="gap: 10px;">
          <div>
            <h5 class="mb-0 font-weight-bold" style="color: #111827;">Supplier Bills &amp; Payment Entries</h5>
            <small class="text-muted">All purchase bills and supplier payment entries</small>
          </div>
          <div class="btn-group btn-group-sm">
            <button
              type="button"
              :class="['btn', entriesFilters.period === 'day' ? 'btn-primary' : 'btn-outline-primary']"
              @click="setEntriesPeriod('day')"
            >Today</button>
            <button
              type="button"
              :class="['btn', entriesFilters.period === 'month' ? 'btn-primary' : 'btn-outline-primary']"
              @click="setEntriesPeriod('month')"
            >This Month</button>
            <button
              type="button"
              :class="['btn', entriesFilters.period === 'all' ? 'btn-primary' : 'btn-outline-primary']"
              @click="setEntriesPeriod('all')"
            >All Time</button>
          </div>
        </div>

        <div
          class="d-flex flex-wrap align-items-center justify-content-between p-2 px-3 rounded border mb-3"
          style="background: #f8f9fc; border-color: #e2e8f0 !important; gap: 10px;"
        >
          <div class="d-flex flex-wrap align-items-center" style="gap: 8px;">
            <b-form-input
              v-model="entriesFilters.search"
              size="sm"
              placeholder="Search supplier, purchase ref, phone..."
              style="width: 240px;"
              @input="onEntriesSearchInput"
            />
            <b-form-select
              v-model="entriesFilters.provider_id"
              size="sm"
              :options="entriesProviderOptions"
              style="width: 200px;"
              @change="fetchEntries(1)"
            />
            <b-form-select
              v-model="entriesFilters.entry_type"
              size="sm"
              :options="[
                { value: 'all', text: 'All Entries' },
                { value: 'payable', text: 'Purchase Bills Only' },
                { value: 'paid', text: 'Supplier Payments Only' },
                { value: 'unpaid', text: 'Unpaid Bills Only' }
              ]"
              style="width: 190px;"
              @change="fetchEntries(1)"
            />
            <b-form-select
              v-model="entriesFilters.per_page"
              size="sm"
              :options="[
                { value: 10, text: 'Show 10' },
                { value: 25, text: 'Show 25' },
                { value: 50, text: 'Show 50' },
                { value: 100, text: 'Show 100' }
              ]"
              style="width: 110px;"
              @change="fetchEntries(1)"
            />
          </div>

          <div class="d-flex flex-wrap align-items-center small" style="gap: 12px; color: #1f2937;">
            <span><strong>Entries:</strong> {{ entriesSummary.total_entries.toLocaleString() }}</span>
            <span>
              <strong>New Payable:</strong>
              <span class="font-weight-bold text-danger">{{ currency }} {{ formatMoney(entriesSummary.total_new_payable) }}</span>
            </span>
            <span>
              <strong>Paid:</strong>
              <span class="font-weight-bold text-success">{{ currency }} {{ formatMoney(entriesSummary.total_paid) }}</span>
            </span>
          </div>
        </div>

        <div v-if="entriesLoading" class="text-center py-5 text-muted">
          <div class="spinner spinner-primary mr-2"></div>
          Loading supplier entries...
        </div>

        <div v-else class="table-responsive">
          <table class="table table-hover table-bordered table-sm mb-0 align-middle">
            <thead style="background: #f8f9fc; color: #1f2937;">
              <tr>
                <th>Date</th>
                <th>Type</th>
                <th>Purchase / Payment Ref</th>
                <th>Supplier</th>
                <th>Branch</th>
                <th class="text-right">Bill Total</th>
                <th class="text-right">New Payable</th>
                <th class="text-right">Paid</th>
                <th class="text-right">Bill Remaining</th>
                <th class="text-right">Supplier Total Payable</th>
                <th>Due Date</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="!entriesItems.length">
                <td colspan="11" class="text-center text-muted py-4">No entries found.</td>
              </tr>
              <tr v-for="e in entriesItems" :key="e.key">
                <td class="small text-nowrap">{{ e.entry_date }}</td>
                <td>
                  <span v-if="e.entry_type === 'payable'" class="badge badge-danger">New Payable</span>
                  <span v-else class="badge badge-success">Paid</span>
                </td>
                <td class="small text-nowrap">
                  <router-link :to="'/app/purchases/detail/' + e.purchase_id" class="font-weight-bold">
                    {{ e.ref }}
                  </router-link>
                  <div v-if="e.payment_ref" class="text-muted" style="font-size: 0.72rem;">Pay: {{ e.payment_ref }}</div>
                </td>
                <td class="small">
                  <div class="font-weight-bold" style="color: #0f766e;">{{ e.provider_name }}</div>
                  <div class="text-muted" v-if="e.provider_phone">{{ e.provider_phone }}</div>
                </td>
                <td class="small">{{ e.warehouse_name }}</td>
                <td class="text-right small">{{ formatMoney(e.bill_total) }}</td>
                <td class="text-right">
                  <span v-if="e.new_payable > 0" class="font-weight-bold text-danger">{{ formatMoney(e.new_payable) }}</span>
                  <span v-else class="text-muted">-</span>
                </td>
                <td class="text-right">
                  <span v-if="e.paid > 0" class="font-weight-bold text-success">{{ formatMoney(e.paid) }}</span>
                  <span v-else class="text-muted">-</span>
                </td>
                <td class="text-right small font-weight-bold" style="color: #b45309;">
                  {{ e.bill_remaining > 0 ? formatMoney(e.bill_remaining) : '-' }}
                </td>
                <td class="text-right font-weight-bold" style="color: #111827;">
                  {{ e.supplier_total_payable > 0 ? formatMoney(e.supplier_total_payable) : '-' }}
                </td>
                <td class="small text-nowrap">{{ e.payment_due_date || '-' }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <div
          v-if="entriesMeta.total > 0"
          class="d-flex flex-wrap align-items-center justify-content-between mt-3"
          style="gap: 10px;"
        >
          <div class="small text-muted">
            Page {{ entriesMeta.current_page }} of {{ entriesMeta.last_page }} ({{ entriesMeta.total.toLocaleString() }} entries)
          </div>
          <div class="mx-auto">
            <b-pagination
              v-model="entriesMeta.current_page"
              :total-rows="entriesMeta.total"
              :per-page="entriesMeta.per_page"
              size="sm"
              class="mb-0"
              @change="fetchEntries"
            />
          </div>
          <div style="width: 140px;" class="d-none d-md-block"></div>
        </div>
      </b-card>
    </template>

    <!-- Log Supplier Follow-Up / Payment Commitment Modal -->
    <b-modal
      id="Supplier_Followup_Modal"
      size="lg"
      hide-footer
      :title="activeSupplier ? 'Supplier Follow-Up & Payment Plan — ' + activeSupplier.name : 'Log Supplier Follow-Up'"
    >
      <div v-if="historyLoading" class="text-center py-4 text-muted">
        Loading unpaid purchase bills &amp; follow-up history...
      </div>
      <div v-else-if="activeSupplier">
        <div
          class="d-flex flex-wrap justify-content-between align-items-center p-2 px-3 rounded border mb-3"
          style="background: #f8f9fc; border-color: #e2e8f0 !important; color: #1f2937;"
        >
          <div class="small">
            <strong>{{ activeSupplier.name }}</strong>
            <span v-if="activeSupplier.phone"> · {{ activeSupplier.phone }}</span>
          </div>
          <div class="small">
            Remaining Payable:
            <strong class="text-danger">{{ currency }} {{ formatMoney(activeSupplier.remaining_payable) }}</strong>
            <span v-if="activeSupplier.overdue_amount > 0" class="ml-2 badge badge-danger">
              Overdue: {{ formatMoney(activeSupplier.overdue_amount) }}
            </span>
          </div>
        </div>

        <b-form @submit.prevent="submitFollowup" class="mb-4">
          <b-row>
            <b-col md="4">
              <b-form-group label="Contact Method *">
                <b-form-select v-model="form.contact_method" :options="contactMethodOptions" required />
              </b-form-group>
            </b-col>
            <b-col md="4">
              <b-form-group label="Outcome / Status *">
                <b-form-select v-model="form.outcome" :options="outcomeOptions" required />
              </b-form-group>
            </b-col>
            <b-col md="4">
              <b-form-group label="Purchase Bill (Optional)">
                <b-form-select v-model="form.purchase_id" :options="unpaidPurchaseOptions" />
              </b-form-group>
            </b-col>
          </b-row>

          <b-row>
            <b-col md="4">
              <b-form-group label="Scheduled / Committed Amount">
                <b-form-input v-model="form.scheduled_amount" type="number" step="0.01" min="0" placeholder="0.00" />
              </b-form-group>
            </b-col>
            <b-col md="4">
              <b-form-group label="Scheduled Payment Date">
                <b-form-input v-model="form.scheduled_date" type="date" />
              </b-form-group>
            </b-col>
            <b-col md="4">
              <b-form-group label="Next Follow-Up Date">
                <b-form-input v-model="form.next_follow_up_date" type="date" />
              </b-form-group>
            </b-col>
          </b-row>

          <b-form-group label="Notes / Supplier Discussion">
            <b-form-textarea
              v-model="form.notes"
              rows="2"
              placeholder="e.g. Agreed to settle PR_0227 via bank transfer on Thursday after pending RMA credit adjustment..."
            />
          </b-form-group>

          <div class="text-right">
            <b-button variant="outline-secondary" size="sm" class="mr-2" @click="$bvModal.hide('Supplier_Followup_Modal')">
              Cancel
            </b-button>
            <b-button type="submit" variant="primary" size="sm" :disabled="savingFollowup">
              {{ savingFollowup ? 'Saving...' : 'Save Follow-Up' }}
            </b-button>
          </div>
        </b-form>

        <div class="font-weight-bold small mb-2" style="color: #1f2937;">
          Previous Supplier Follow-Up History ({{ historyFollowups.length }})
        </div>
        <div class="table-responsive" style="max-height: 240px; overflow-y: auto;">
          <table class="table table-sm table-bordered mb-0">
            <thead style="background: #f8f9fc; color: #1f2937;">
              <tr>
                <th>Date</th>
                <th>Method / Outcome</th>
                <th>Scheduled</th>
                <th>Next Follow-Up</th>
                <th>Notes</th>
                <th>By</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="!historyFollowups.length">
                <td colspan="6" class="text-center text-muted py-3">No previous follow-ups recorded.</td>
              </tr>
              <tr v-for="f in historyFollowups" :key="f.id">
                <td class="small text-nowrap">{{ f.created_at }}</td>
                <td class="small">
                  <span class="badge badge-info mr-1">{{ f.contact_method }}</span>
                  <strong>{{ outcomeLabel(f.outcome) }}</strong>
                  <div v-if="f.purchase_ref" class="text-muted">{{ f.purchase_ref }}</div>
                </td>
                <td class="small text-nowrap">
                  <span v-if="f.scheduled_amount">{{ currency }} {{ formatMoney(f.scheduled_amount) }}</span>
                  <div v-if="f.scheduled_date" class="text-muted">{{ f.scheduled_date }}</div>
                </td>
                <td class="small text-nowrap">{{ f.next_follow_up_date || '-' }}</td>
                <td class="small">{{ f.notes || '-' }}</td>
                <td class="small text-muted">{{ f.logged_by }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </b-modal>
  </div>
</template>

<script>
import { mapGetters } from "vuex";
import NProgress from "nprogress";

export default {
  metaInfo: {
    title: "Supplier Recovery & Payable Desk"
  },
  data() {
    return {
      activeTab: "desk",
      loading: false,
      warehouse_id: null,
      warehouses: [],
      queue: "overdue",
      search: "",
      perPage: 10,
      searchTimer: null,
      kpis: {
        total_payable: 0,
        total_paid_all_time: 0,
        overdue_amount: 0,
        due_today_amount: 0,
        due_soon_amount: 0,
        paid_today: 0,
        paid_this_month: 0,
        followups_today: 0
      },
      counts: {
        overdue: 0,
        due_today: 0,
        due_soon: 0,
        scheduled_today: 0,
        all: 0
      },
      items: [],
      meta: {
        current_page: 1,
        last_page: 1,
        per_page: 10,
        total: 0
      },
      entriesLoading: false,
      entriesItems: [],
      entriesProviders: [],
      entriesSearchTimer: null,
      entriesFilters: {
        period: "month",
        provider_id: "all",
        entry_type: "all",
        search: "",
        per_page: 10
      },
      entriesMeta: {
        current_page: 1,
        last_page: 1,
        per_page: 10,
        total: 0
      },
      entriesSummary: {
        total_entries: 0,
        total_new_payable: 0,
        total_paid: 0
      },
      activeSupplier: null,
      historyLoading: false,
      historyFollowups: [],
      historyUnpaidPurchases: [],
      savingFollowup: false,
      form: {
        purchase_id: null,
        contact_method: "call",
        outcome: "payment_scheduled",
        scheduled_amount: "",
        scheduled_date: "",
        next_follow_up_date: "",
        notes: ""
      },
      contactMethodOptions: [
        { value: "call", text: "Phone Call" },
        { value: "whatsapp", text: "WhatsApp" },
        { value: "sms", text: "SMS" },
        { value: "visit", text: "In-Person Visit" },
        { value: "bank_transfer", text: "Bank / Transfer Advice" }
      ],
      outcomeOptions: [
        { value: "payment_scheduled", text: "Payment Scheduled" },
        { value: "partial_paid", text: "Partial Payment Sent" },
        { value: "extension_agreed", text: "Due Date Extension Agreed" },
        { value: "dispute_pending_return", text: "Pending Return / RMA Hold" },
        { value: "awaiting_invoice", text: "Awaiting Final Invoice / Ledger" },
        { value: "no_answer", text: "No Answer" },
        { value: "settled", text: "Settled / Cleared" }
      ]
    };
  },
  computed: {
    ...mapGetters(["currentUser"]),
    currency() {
      return (this.currentUser && this.currentUser.currency) || "Rs";
    },
    warehouseOptions() {
      return (this.warehouses || []).map(w => ({ label: w.name, value: w.id }));
    },
    entriesProviderOptions() {
      const opts = [{ value: "all", text: "All Suppliers" }];
      (this.entriesProviders || []).forEach(p => {
        opts.push({ value: p.id, text: p.name });
      });
      return opts;
    },
    unpaidPurchaseOptions() {
      const opts = [{ value: null, text: "All / General Account" }];
      (this.historyUnpaidPurchases || []).forEach(p => {
        opts.push({
          value: p.id,
          text: `${p.Ref} (Due: ${this.currency} ${this.formatMoney(p.due)}${p.payment_due_date ? " · " + p.payment_due_date : ""})`
        });
      });
      return opts;
    }
  },
  created() {
    this.fetchDesk(1);
  },
  methods: {
    formatMoney(val) {
      return Number(val || 0).toLocaleString("en-US", {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
      });
    },
    outcomeLabel(code) {
      const match = this.outcomeOptions.find(o => o.value === code);
      return match ? match.text : code;
    },
    whatsappUrl(s) {
      const raw = String(s.phone || "").replace(/[^0-9]/g, "");
      const intl = raw.startsWith("0") ? "92" + raw.slice(1) : raw;
      const msg = encodeURIComponent(
        `Assalam-o-Alaikum ${s.name}, reaching out from Al Madina Electronics Accounts regarding our account payable balance of ${this.currency} ${this.formatMoney(s.remaining_payable)}.`
      );
      return `https://wa.me/${intl}?text=${msg}`;
    },
    switchTab(tab) {
      this.activeTab = tab;
      if (tab === "entries" && !this.entriesItems.length) {
        this.fetchEntries(1);
      }
    },
    onWarehouseChange() {
      this.fetchDesk(1);
      if (this.activeTab === "entries") {
        this.fetchEntries(1);
      }
    },
    refreshCurrentTab() {
      if (this.activeTab === "entries") {
        this.fetchEntries(this.entriesMeta.current_page);
      } else {
        this.fetchDesk(this.meta.current_page);
      }
    },
    switchQueue(q) {
      this.queue = q;
      this.fetchDesk(1);
    },
    onSearchInput() {
      clearTimeout(this.searchTimer);
      this.searchTimer = setTimeout(() => {
        this.fetchDesk(1);
      }, 350);
    },
    fetchDesk(page = 1) {
      this.loading = true;
      NProgress.start();
      axios
        .get("supplier-recovery-desk", {
          params: {
            queue: this.queue,
            warehouse_id: this.warehouse_id || undefined,
            search: this.search || undefined,
            per_page: this.perPage,
            page
          }
        })
        .then(res => {
          const d = res.data || {};
          this.warehouses = d.warehouses || [];
          this.kpis = d.kpis || this.kpis;
          this.counts = d.counts || this.counts;
          this.items = d.items || [];
          this.meta = d.meta || this.meta;
        })
        .catch(() => {
          this.$root.$bvToast.toast("Failed to load Supplier Recovery Desk.", {
            title: "Error",
            variant: "danger",
            solid: true
          });
        })
        .finally(() => {
          this.loading = false;
          NProgress.done();
        });
    },
    setEntriesPeriod(period) {
      this.entriesFilters.period = period;
      this.fetchEntries(1);
    },
    onEntriesSearchInput() {
      clearTimeout(this.entriesSearchTimer);
      this.entriesSearchTimer = setTimeout(() => {
        this.fetchEntries(1);
      }, 350);
    },
    fetchEntries(page = 1) {
      this.entriesLoading = true;
      NProgress.start();
      axios
        .get("supplier-recovery-desk/entries", {
          params: {
            period: this.entriesFilters.period,
            warehouse_id: this.warehouse_id || undefined,
            provider_id: this.entriesFilters.provider_id,
            entry_type: this.entriesFilters.entry_type,
            search: this.entriesFilters.search || undefined,
            per_page: this.entriesFilters.per_page,
            page
          }
        })
        .then(res => {
          const d = res.data || {};
          this.entriesItems = d.items || [];
          this.entriesMeta = d.meta || this.entriesMeta;
          this.entriesSummary = d.summary || this.entriesSummary;
          if (Array.isArray(d.providers) && d.providers.length) {
            this.entriesProviders = d.providers;
          }
        })
        .catch(() => {
          this.$root.$bvToast.toast("Failed to load supplier entries.", {
            title: "Error",
            variant: "danger",
            solid: true
          });
        })
        .finally(() => {
          this.entriesLoading = false;
          NProgress.done();
        });
    },
    openFollowupModal(supplier) {
      this.activeSupplier = supplier;
      this.form = {
        purchase_id: null,
        contact_method: "call",
        outcome: "payment_scheduled",
        scheduled_amount: "",
        scheduled_date: "",
        next_follow_up_date: "",
        notes: ""
      };
      this.historyFollowups = [];
      this.historyUnpaidPurchases = [];
      this.historyLoading = true;
      this.$bvModal.show("Supplier_Followup_Modal");

      axios
        .get(`supplier-recovery-desk/${supplier.id}/history`)
        .then(res => {
          const d = res.data || {};
          this.historyFollowups = d.followups || [];
          this.historyUnpaidPurchases = d.unpaid_purchases || [];
        })
        .catch(() => {
          this.$root.$bvToast.toast("Failed to load supplier history.", {
            title: "Error",
            variant: "danger",
            solid: true
          });
        })
        .finally(() => {
          this.historyLoading = false;
        });
    },
    submitFollowup() {
      if (!this.activeSupplier) return;
      this.savingFollowup = true;
      NProgress.start();

      axios
        .post(`supplier-recovery-desk/${this.activeSupplier.id}/followup`, {
          purchase_id: this.form.purchase_id || null,
          contact_method: this.form.contact_method,
          outcome: this.form.outcome,
          scheduled_amount: this.form.scheduled_amount !== "" ? Number(this.form.scheduled_amount) : null,
          scheduled_date: this.form.scheduled_date || null,
          next_follow_up_date: this.form.next_follow_up_date || null,
          notes: this.form.notes || null
        })
        .then(res => {
          this.$root.$bvToast.toast((res.data && res.data.message) || "Follow-up saved.", {
            title: "Saved",
            variant: "success",
            solid: true
          });
          this.$bvModal.hide("Supplier_Followup_Modal");
          this.fetchDesk(this.meta.current_page);
        })
        .catch(err => {
          const msg =
            (err && err.response && err.response.data && err.response.data.message) ||
            "Failed to save follow-up.";
          this.$root.$bvToast.toast(msg, {
            title: "Error",
            variant: "danger",
            solid: true
          });
        })
        .finally(() => {
          this.savingFollowup = false;
          NProgress.done();
        });
    }
  }
};
</script>

<style scoped>
.srd-header {
  background: linear-gradient(135deg, #0f766e 0%, #115e59 100%);
  border-radius: 14px;
  padding: 20px 24px;
  color: #fff;
  box-shadow: 0 6px 20px rgba(15, 118, 110, 0.22);
}

.srd-main-tabs {
  display: inline-flex;
  flex-wrap: wrap;
  background: #ffffff;
  border: 1px solid #e2e8f0;
  border-radius: 10px;
  padding: 4px;
  gap: 6px;
  box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
}

.srd-main-tab-btn {
  display: inline-flex;
  align-items: center;
  border: 0;
  background: transparent;
  color: #475569;
  font-weight: 600;
  font-size: 0.9rem;
  padding: 8px 18px;
  border-radius: 7px;
  cursor: pointer;
}

.srd-main-tab-btn:hover {
  background: #f1f5f9;
  color: #1e293b;
}

.srd-main-tab-btn.active {
  background: #0f766e;
  color: #ffffff;
}

.srd-kpi-card {
  display: flex;
  align-items: center;
  background: #fff;
  border-radius: 12px;
  padding: 18px 20px;
  box-shadow: 0 2px 10px rgba(15, 23, 42, 0.06);
  border: 1px solid #eef2f7;
  height: 100%;
}

.srd-kpi-clickable {
  cursor: pointer;
  transition: transform 0.12s ease, box-shadow 0.12s ease;
}

.srd-kpi-clickable:hover {
  transform: translateY(-2px);
  box-shadow: 0 6px 16px rgba(15, 23, 42, 0.1);
}

.srd-kpi-icon {
  width: 48px;
  height: 48px;
  border-radius: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
  color: #fff;
  flex-shrink: 0;
  margin-right: 14px;
}

.srd-kpi-label {
  font-size: 0.8rem;
  color: #64748b;
  font-weight: 600;
  margin-bottom: 4px;
}

.srd-kpi-value {
  font-size: 1.25rem;
  font-weight: 700;
  color: #111827;
  line-height: 1.2;
}

.srd-kpi-sub {
  font-size: 0.75rem;
  color: #6b7280;
  margin-top: 4px;
}

.srd-queue-btn {
  border: 1px solid #cbd5e1;
  background: #ffffff;
  color: #334155;
  font-size: 0.82rem;
  font-weight: 600;
  padding: 6px 12px;
  border-radius: 8px;
  cursor: pointer;
}

.srd-queue-btn.active {
  background: #0f766e;
  border-color: #0f766e;
  color: #ffffff;
}

.srd-rma-pill {
  display: inline-block;
  background: #fef3c7;
  color: #92400e;
  border: 1px solid #fcd34d;
  border-radius: 4px;
  padding: 1px 6px;
  font-size: 0.72rem;
  font-weight: 600;
}

.srd-outcome-pill {
  display: inline-block;
  background: #eef2ff;
  color: #3730a3;
  border: 1px solid #c7d2fe;
  border-radius: 4px;
  padding: 1px 6px;
  font-size: 0.72rem;
  font-weight: 600;
}

.srd-kpi-grid {
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  gap: 14px;
}

@media (max-width: 1360px) {
  .srd-kpi-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}

@media (max-width: 768px) {
  .srd-kpi-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 520px) {
  .srd-kpi-grid {
    grid-template-columns: 1fr;
  }
}
</style>

<style>
.srd-warehouse-select .vs__dropdown-toggle {
  background: #ffffff !important;
  border: 1px solid rgba(255, 255, 255, 0.35) !important;
  border-radius: 8px;
  min-height: 36px;
}
.srd-warehouse-select .vs__selected,
.srd-warehouse-select .vs__search {
  color: #1f2937 !important;
  font-size: 0.85rem;
}
.srd-warehouse-select .vs__dropdown-menu {
  background: #ffffff !important;
  color: #1f2937 !important;
  min-width: 340px !important;
  max-width: 90vw !important;
  right: 0 !important;
  left: auto !important;
  border: 1px solid #e2e8f0 !important;
  border-radius: 8px;
  box-shadow: 0 10px 25px rgba(15, 23, 42, 0.14);
  z-index: 1050;
}
.srd-warehouse-select .vs__dropdown-option {
  color: #1f2937 !important;
  white-space: normal !important;
  word-break: break-word;
  line-height: 1.35;
  padding: 8px 12px !important;
  font-size: 0.85rem;
}
.srd-warehouse-select .vs__dropdown-option--highlight {
  background: #0f766e !important;
  color: #ffffff !important;
}
</style>
