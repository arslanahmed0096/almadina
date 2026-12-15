<template>
  <div class="main-content">
    <!-- Header Banner -->
    <div class="crd-header mb-4">
      <div class="row align-items-center">
        <div class="col-lg-7 col-md-7 mb-2 mb-md-0">
          <h2 class="mb-1 text-white font-weight-bold" style="font-size: 1.45rem;">
            Customer Recovery &amp; Follow-Up Desk
          </h2>
          <p class="mb-0" style="color: rgba(255, 255, 255, 0.88); font-size: 0.9rem;">
            Track outstanding customer balances, received vs remaining amounts, and who to call today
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
                class="crd-warehouse-select"
                @input="fetchDesk(1)"
              />
            </div>
            <b-button
              size="sm"
              style="background: #ffffff; color: #1e293b; border: 1px solid #cbd5e1; font-weight: 600;"
              @click="fetchDesk(meta.current_page)"
            >
              <lucide-icon name="refresh-cw" class="mr-1" />
              Refresh
            </b-button>
          </div>
        </div>
      </div>
    </div>

    <!-- Unified Module Tabs: Recovery Desk | Balance Dashboard | Entries -->
    <div class="crd-main-tabs mb-3">
      <button
        type="button"
        :class="['crd-main-tab-btn', { active: activeMainTab === 'recovery' }]"
        @click="activeMainTab = 'recovery'"
      >
        <lucide-icon name="wallet" class="mr-2" />
        Recovery Desk
        <span v-if="counts.overdue > 0" class="badge badge-danger ml-2">{{ counts.overdue }}</span>
      </button>
      <button
        type="button"
        :class="['crd-main-tab-btn', { active: activeMainTab === 'dashboard' }]"
        @click="activeMainTab = 'dashboard'"
      >
        <lucide-icon name="bar-chart-2" class="mr-2" />
        Balance Dashboard
      </button>
      <button
        type="button"
        :class="['crd-main-tab-btn', { active: activeMainTab === 'entries' }]"
        @click="activeMainTab = 'entries'"
      >
        <lucide-icon name="list" class="mr-2" />
        Entries
      </button>
    </div>

    <!-- TAB 1: RECOVERY DESK -->
    <template v-if="activeMainTab === 'recovery'">
    <!-- 5 KPI Cards -->
    <div class="crd-kpi-grid mb-4">
      <div class="crd-kpi-card crd-kpi-clickable" @click="switchQueue('all')">
        <div class="crd-kpi-icon" style="background: #6d28d9;">
          <lucide-icon name="wallet" />
        </div>
        <div class="crd-kpi-body">
          <div class="crd-kpi-label">Total Remaining from Customers</div>
          <div class="crd-kpi-value">{{ currency }} {{ formatMoney(kpis.total_outstanding) }}</div>
          <div class="crd-kpi-sub">
            {{ counts.all }} customer(s) · Received:
            <strong>{{ currency }} {{ formatMoney(kpis.total_received_all_time) }}</strong>
          </div>
        </div>
      </div>

      <div class="crd-kpi-card crd-kpi-clickable" @click="switchQueue('overdue')">
        <div class="crd-kpi-icon" style="background: #dc2626;">
          <lucide-icon name="alert-triangle" />
        </div>
        <div class="crd-kpi-body">
          <div class="crd-kpi-label">Overdue — Call Immediately</div>
          <div class="crd-kpi-value text-danger">{{ currency }} {{ formatMoney(kpis.overdue_amount) }}</div>
          <div class="crd-kpi-sub">
            <strong>{{ counts.overdue }}</strong> customer(s) past due date
          </div>
        </div>
      </div>

      <div class="crd-kpi-card crd-kpi-clickable" @click="switchQueue('due_today')">
        <div class="crd-kpi-icon" style="background: #f59e0b;">
          <lucide-icon name="clock" />
        </div>
        <div class="crd-kpi-body">
          <div class="crd-kpi-label">Due Today</div>
          <div class="crd-kpi-value" style="color: #b45309;">
            {{ currency }} {{ formatMoney(kpis.due_today_amount) }}
          </div>
          <div class="crd-kpi-sub">
            <strong>{{ counts.due_today }}</strong> customer(s) due today
          </div>
        </div>
      </div>

      <div class="crd-kpi-card crd-kpi-clickable" @click="switchQueue('due_soon')">
        <div class="crd-kpi-icon" style="background: #0284c7;">
          <lucide-icon name="calendar" />
        </div>
        <div class="crd-kpi-body">
          <div class="crd-kpi-label">Due in 2 Days</div>
          <div class="crd-kpi-value" style="color: #0369a1;">
            {{ currency }} {{ formatMoney(kpis.due_soon_amount) }}
          </div>
          <div class="crd-kpi-sub">
            <strong>{{ counts.due_soon }}</strong> customer(s) due in next 2 days
          </div>
        </div>
      </div>

      <div class="crd-kpi-card">
        <div class="crd-kpi-icon" style="background: #10b981;">
          <lucide-icon name="check-circle" />
        </div>
        <div class="crd-kpi-body">
          <div class="crd-kpi-label">Received (Today / Month)</div>
          <div class="crd-kpi-value text-success">{{ currency }} {{ formatMoney(kpis.received_today) }}</div>
          <div class="crd-kpi-sub">
            This Month: <strong>{{ currency }} {{ formatMoney(kpis.received_this_month) }}</strong> ·
            Calls Today: <strong>{{ kpis.followups_today }}</strong>
          </div>
        </div>
      </div>
    </div>

    <!-- Call Queue Tabs & Table -->
    <b-card class="shadow-sm border-0">
      <!-- Priority Queue Pills -->
      <div class="d-flex flex-wrap align-items-center justify-content-between mb-3" style="gap: 10px;">
        <div class="d-flex flex-wrap" style="gap: 6px;">
          <button
            type="button"
            :class="['crd-queue-btn', { active: queue === 'overdue', 'is-danger': true }]"
            @click="switchQueue('overdue')"
          >
            Overdue (Call Now)
            <span class="badge badge-danger ml-1">{{ counts.overdue }}</span>
          </button>
          <button
            type="button"
            :class="['crd-queue-btn', { active: queue === 'due_today' }]"
            @click="switchQueue('due_today')"
          >
            Due Today
            <span class="badge badge-warning ml-1">{{ counts.due_today }}</span>
          </button>
          <button
            type="button"
            :class="['crd-queue-btn', { active: queue === 'due_soon' }]"
            @click="switchQueue('due_soon')"
          >
            Due in 2 Days
            <span class="badge badge-info ml-1">{{ counts.due_soon }}</span>
          </button>
          <button
            type="button"
            :class="['crd-queue-btn', { active: queue === 'followup_today' }]"
            @click="switchQueue('followup_today')"
          >
            Follow-Up / Promised Today
            <span class="badge badge-primary ml-1">{{ counts.followup_today }}</span>
          </button>
          <button
            type="button"
            :class="['crd-queue-btn', { active: queue === 'all' }]"
            @click="switchQueue('all')"
          >
            All Outstanding
            <span class="badge badge-secondary ml-1">{{ counts.all }}</span>
          </button>
        </div>

        <div class="d-flex flex-wrap align-items-center" style="gap: 8px;">
          <b-form-input
            v-model="search"
            size="sm"
            placeholder="Search customer, phone, code..."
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
        Loading recovery call list...
      </div>

      <div v-else class="table-responsive">
        <table class="table table-hover table-bordered table-sm mb-0 align-middle">
          <thead style="background: #f8f9fc; color: #1f2937;">
            <tr>
              <th>Status</th>
              <th>Customer &amp; Contact</th>
              <th class="text-right">Total Billed</th>
              <th class="text-right">Received</th>
              <th class="text-right">Remaining</th>
              <th class="text-right">Overdue / Due</th>
              <th>Last Call / Follow-Up</th>
              <th class="text-center" style="width: 210px;">Actions</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="!items.length">
              <td colspan="8" class="text-center text-muted py-4">
                No customers in this queue.
              </td>
            </tr>
            <tr v-for="c in items" :key="c.id">
              <td class="text-nowrap">
                <span v-if="c.priority === 'overdue'" class="badge badge-danger px-2 py-1">
                  OVERDUE {{ c.days_overdue }}d
                </span>
                <span v-else-if="c.priority === 'due_today'" class="badge badge-warning px-2 py-1">
                  DUE TODAY
                </span>
                <span v-else-if="c.priority === 'due_soon'" class="badge badge-info px-2 py-1">
                  DUE SOON
                </span>
                <span v-else-if="c.priority === 'followup_today'" class="badge badge-primary px-2 py-1">
                  FOLLOW-UP
                </span>
                <span v-else class="badge badge-secondary px-2 py-1">
                  BALANCE
                </span>
                <div class="small text-muted mt-1" v-if="c.next_due_date">
                  Due: {{ c.next_due_date }}
                </div>
              </td>

              <td>
                <router-link
                  :to="'/app/People/customers/' + c.id + '/ledger'"
                  class="font-weight-bold"
                  style="color: #4f46e5;"
                >
                  {{ c.name }}
                </router-link>
                <div class="small text-muted">
                  <span v-if="c.code">{{ c.code }}</span>
                  <span v-if="c.city"> · {{ c.city }}</span>
                  <span> · {{ c.unpaid_invoices_count }} unpaid inv.</span>
                </div>
                <div class="small mt-1" v-if="c.phone">
                  <a :href="'tel:' + c.phone" class="font-weight-bold text-dark mr-2">
                    {{ c.phone }}
                  </a>
                  <a
                    :href="whatsappUrl(c)"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="badge badge-success"
                    title="Send WhatsApp Reminder"
                  >
                    WhatsApp
                  </a>
                </div>
              </td>

              <td class="text-right small">{{ formatMoney(c.total_billed) }}</td>
              <td class="text-right small font-weight-bold text-success">
                {{ formatMoney(c.total_received) }}
              </td>
              <td class="text-right font-weight-bold" style="color: #111827;">
                {{ currency }} {{ formatMoney(c.remaining_balance) }}
              </td>
              <td class="text-right small">
                <div v-if="c.overdue_amount > 0" class="font-weight-bold text-danger">
                  Overdue: {{ formatMoney(c.overdue_amount) }}
                </div>
                <div v-if="c.due_today_amount > 0" class="font-weight-bold" style="color: #b45309;">
                  Today: {{ formatMoney(c.due_today_amount) }}
                </div>
                <div v-if="c.due_soon_amount > 0" class="text-info">
                  Next 2d: {{ formatMoney(c.due_soon_amount) }}
                </div>
                <span v-if="!c.overdue_amount && !c.due_today_amount && !c.due_soon_amount" class="text-muted">-</span>
              </td>

              <td class="small" style="max-width: 240px;">
                <template v-if="c.last_followup">
                  <div>
                    <span class="badge badge-light border text-dark mr-1">
                      {{ outcomeLabel(c.last_followup.outcome) }}
                    </span>
                    <span class="text-muted">via {{ c.last_followup.contact_method }}</span>
                  </div>
                  <div v-if="c.last_followup.promised_date" class="text-primary mt-1">
                    Promised: {{ c.last_followup.promised_date }}
                    <span v-if="c.last_followup.promised_amount">
                      ({{ currency }} {{ formatMoney(c.last_followup.promised_amount) }})
                    </span>
                  </div>
                  <div v-if="c.last_followup.next_follow_up_date" class="text-muted">
                    Next call: <strong>{{ c.last_followup.next_follow_up_date }}</strong>
                  </div>
                  <div v-if="c.last_followup.notes" class="text-muted text-truncate" :title="c.last_followup.notes">
                    {{ c.last_followup.notes }}
                  </div>
                </template>
                <span v-else class="text-muted">No call logged yet</span>
              </td>

              <td class="text-center text-nowrap">
                <b-button
                  size="sm"
                  variant="primary"
                  class="mr-1 py-1 px-2"
                  @click="openFollowupModal(c)"
                >
                  Log Call
                </b-button>
                <router-link
                  :to="'/app/People/customers/' + c.id + '/ledger'"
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
          Page {{ meta.current_page }} of {{ meta.last_page }} ({{ meta.total }} customer(s))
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

    <!-- TAB 2 & 3: BALANCE DASHBOARD & ENTRIES -->
    <template v-else>
      <customer-balance-dashboard
        :embedded="true"
        :external-tab="activeMainTab === 'entries' ? 'entries' : 'dashboard'"
      />
    </template>

    <!-- Log Call / Follow-Up & History Modal -->
    <b-modal
      id="Recovery_Followup_Modal"
      size="lg"
      hide-footer
      :title="activeCustomer ? 'Follow-Up & Call Log — ' + activeCustomer.name : 'Log Follow-Up'"
    >
      <div v-if="historyLoading" class="text-center py-4 text-muted">
        Loading customer invoices &amp; call history...
      </div>
      <div v-else-if="activeCustomer">
        <!-- Customer Balance Strip -->
        <div
          class="d-flex flex-wrap justify-content-between align-items-center p-2 px-3 rounded border mb-3"
          style="background: #f8f9fc; border-color: #e2e8f0 !important; color: #1f2937;"
        >
          <div class="small">
            <strong>{{ activeCustomer.name }}</strong>
            <span v-if="activeCustomer.phone"> · {{ activeCustomer.phone }}</span>
          </div>
          <div class="small">
            Remaining:
            <strong class="text-danger">{{ currency }} {{ formatMoney(activeCustomer.remaining_balance) }}</strong>
            <span v-if="activeCustomer.overdue_amount > 0" class="ml-2 badge badge-danger">
              Overdue: {{ formatMoney(activeCustomer.overdue_amount) }}
            </span>
          </div>
        </div>

        <!-- Log New Follow-Up Form -->
        <b-form @submit.prevent="submitFollowup" class="mb-4">
          <b-row>
            <b-col md="4">
              <b-form-group label="Contact Method *">
                <b-form-select v-model="form.contact_method" :options="contactMethodOptions" required />
              </b-form-group>
            </b-col>
            <b-col md="4">
              <b-form-group label="Call Outcome *">
                <b-form-select v-model="form.outcome" :options="outcomeOptions" required />
              </b-form-group>
            </b-col>
            <b-col md="4">
              <b-form-group label="Invoice (Optional)">
                <b-form-select v-model="form.sale_id" :options="unpaidInvoiceOptions" />
              </b-form-group>
            </b-col>
          </b-row>

          <b-row>
            <b-col md="4">
              <b-form-group label="Promised Amount">
                <b-form-input v-model="form.promised_amount" type="number" step="0.01" min="0" placeholder="0.00" />
              </b-form-group>
            </b-col>
            <b-col md="4">
              <b-form-group label="Promised Payment Date">
                <b-form-input v-model="form.promised_date" type="date" />
              </b-form-group>
            </b-col>
            <b-col md="4">
              <b-form-group label="Next Follow-Up Date">
                <b-form-input v-model="form.next_follow_up_date" type="date" />
              </b-form-group>
            </b-col>
          </b-row>

          <b-form-group label="Call Notes / Customer Response">
            <b-form-textarea
              v-model="form.notes"
              rows="2"
              placeholder="e.g. Customer promised to pay Rs 25,000 on Friday via bank transfer..."
            />
          </b-form-group>

          <div class="text-right">
            <b-button variant="outline-secondary" size="sm" class="mr-2" @click="$bvModal.hide('Recovery_Followup_Modal')">
              Cancel
            </b-button>
            <b-button type="submit" variant="primary" size="sm" :disabled="savingFollowup">
              {{ savingFollowup ? 'Saving...' : 'Save Follow-Up' }}
            </b-button>
          </div>
        </b-form>

        <!-- Previous Follow-Ups History -->
        <div class="font-weight-bold small mb-2" style="color: #1f2937;">
          Previous Call &amp; Follow-Up History ({{ historyFollowups.length }})
        </div>
        <div class="table-responsive" style="max-height: 240px; overflow-y: auto;">
          <table class="table table-sm table-bordered mb-0">
            <thead style="background: #f8f9fc; color: #1f2937;">
              <tr>
                <th>Date</th>
                <th>Method / Outcome</th>
                <th>Promised</th>
                <th>Next Call</th>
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
                  <div v-if="f.sale_ref" class="text-muted">{{ f.sale_ref }}</div>
                </td>
                <td class="small text-nowrap">
                  <span v-if="f.promised_amount">{{ currency }} {{ formatMoney(f.promised_amount) }}</span>
                  <div v-if="f.promised_date" class="text-muted">{{ f.promised_date }}</div>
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
import CustomerBalanceDashboard from "./CustomerBalanceDashboard.vue";

export default {
  metaInfo: {
    title: "Customer Recovery Desk"
  },
  components: {
    CustomerBalanceDashboard
  },
  data() {
    return {
      activeMainTab: "recovery",
      loading: false,
      warehouse_id: null,
      warehouses: [],
      queue: "overdue",
      search: "",
      perPage: 10,
      searchTimer: null,
      kpis: {
        total_outstanding: 0,
        total_received_all_time: 0,
        overdue_amount: 0,
        due_today_amount: 0,
        due_soon_amount: 0,
        received_today: 0,
        received_this_month: 0,
        followups_today: 0
      },
      counts: {
        overdue: 0,
        due_today: 0,
        due_soon: 0,
        followup_today: 0,
        all: 0
      },
      items: [],
      meta: {
        current_page: 1,
        last_page: 1,
        per_page: 10,
        total: 0
      },
      activeCustomer: null,
      historyLoading: false,
      historyFollowups: [],
      historyUnpaidSales: [],
      savingFollowup: false,
      form: {
        sale_id: null,
        contact_method: "call",
        outcome: "promised_to_pay",
        promised_amount: "",
        promised_date: "",
        next_follow_up_date: "",
        notes: ""
      },
      contactMethodOptions: [
        { value: "call", text: "Phone Call" },
        { value: "whatsapp", text: "WhatsApp" },
        { value: "sms", text: "SMS" },
        { value: "visit", text: "In-Person Visit" }
      ],
      outcomeOptions: [
        { value: "promised_to_pay", text: "Promised to Pay" },
        { value: "no_answer", text: "No Answer" },
        { value: "phone_off", text: "Phone Off / Unreachable" },
        { value: "callback_requested", text: "Callback Requested" },
        { value: "partial_paid", text: "Partial Payment Made" },
        { value: "dispute", text: "Query / Dispute" },
        { value: "paid", text: "Paid / Settled" }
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
    unpaidInvoiceOptions() {
      const opts = [{ value: null, text: "All / General Account" }];
      (this.historyUnpaidSales || []).forEach(s => {
        opts.push({
          value: s.id,
          text: `${s.Ref} (Due: ${this.currency} ${this.formatMoney(s.due)}${s.credit_due_date ? " · " + s.credit_due_date : ""})`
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
    whatsappUrl(c) {
      const raw = String(c.phone || "").replace(/[^0-9]/g, "");
      const intl = raw.startsWith("0") ? "92" + raw.slice(1) : raw;
      const msg = encodeURIComponent(
        `Assalam-o-Alaikum ${c.name}, this is a polite reminder from Al Madina Electronics regarding your outstanding balance of ${this.currency} ${this.formatMoney(c.remaining_balance)}. Please arrange payment at your earliest convenience. Thank you.`
      );
      return `https://wa.me/${intl}?text=${msg}`;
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
        .get("customer-recovery-desk", {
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
          this.$root.$bvToast.toast("Failed to load Customer Recovery Desk.", {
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
    openFollowupModal(customer) {
      this.activeCustomer = customer;
      this.form = {
        sale_id: null,
        contact_method: "call",
        outcome: "promised_to_pay",
        promised_amount: "",
        promised_date: "",
        next_follow_up_date: "",
        notes: ""
      };
      this.historyFollowups = [];
      this.historyUnpaidSales = [];
      this.historyLoading = true;
      this.$bvModal.show("Recovery_Followup_Modal");

      axios
        .get(`customer-recovery-desk/${customer.id}/history`)
        .then(res => {
          const d = res.data || {};
          this.historyFollowups = d.followups || [];
          this.historyUnpaidSales = d.unpaid_sales || [];
        })
        .catch(() => {
          this.$root.$bvToast.toast("Failed to load customer follow-up history.", {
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
      if (!this.activeCustomer) return;
      this.savingFollowup = true;
      NProgress.start();

      axios
        .post(`customer-recovery-desk/${this.activeCustomer.id}/followup`, {
          sale_id: this.form.sale_id || null,
          contact_method: this.form.contact_method,
          outcome: this.form.outcome,
          promised_amount: this.form.promised_amount !== "" ? Number(this.form.promised_amount) : null,
          promised_date: this.form.promised_date || null,
          next_follow_up_date: this.form.next_follow_up_date || null,
          notes: this.form.notes || null
        })
        .then(res => {
          this.$root.$bvToast.toast((res.data && res.data.message) || "Follow-up saved.", {
            title: "Saved",
            variant: "success",
            solid: true
          });
          this.$bvModal.hide("Recovery_Followup_Modal");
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
.crd-header {
  background: linear-gradient(135deg, #1e3a8a 0%, #4338ca 100%);
  border-radius: 14px;
  padding: 20px 24px;
  color: #fff;
  box-shadow: 0 6px 20px rgba(30, 58, 138, 0.22);
}

.crd-kpi-card {
  display: flex;
  align-items: center;
  background: #fff;
  border-radius: 12px;
  padding: 18px 20px;
  box-shadow: 0 2px 10px rgba(15, 23, 42, 0.06);
  border: 1px solid #eef2f7;
  height: 100%;
}

.crd-kpi-clickable {
  cursor: pointer;
  transition: transform 0.12s ease, box-shadow 0.12s ease;
}

.crd-kpi-clickable:hover {
  transform: translateY(-2px);
  box-shadow: 0 6px 16px rgba(15, 23, 42, 0.1);
}

.crd-kpi-icon {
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

.crd-kpi-label {
  font-size: 0.8rem;
  color: #64748b;
  font-weight: 600;
  margin-bottom: 4px;
}

.crd-kpi-value {
  font-size: 1.25rem;
  font-weight: 700;
  color: #111827;
  line-height: 1.2;
}

.crd-kpi-sub {
  font-size: 0.75rem;
  color: #6b7280;
  margin-top: 4px;
}

.crd-queue-btn {
  border: 1px solid #cbd5e1;
  background: #ffffff;
  color: #334155;
  font-size: 0.82rem;
  font-weight: 600;
  padding: 6px 12px;
  border-radius: 8px;
  cursor: pointer;
}

.crd-queue-btn.active {
  background: #1e3a8a;
  border-color: #1e3a8a;
  color: #ffffff;
}

.crd-main-tabs {
  display: inline-flex;
  flex-wrap: wrap;
  background: #ffffff;
  border: 1px solid #e2e8f0;
  border-radius: 10px;
  padding: 4px;
  gap: 6px;
  box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
}

.crd-main-tab-btn {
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
  transition: all 0.15s ease;
}

.crd-main-tab-btn:hover {
  background: #f1f5f9;
  color: #1e293b;
}

.crd-main-tab-btn.active {
  background: #1e3a8a;
  color: #ffffff;
}

.crd-kpi-grid {
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  gap: 14px;
}

@media (max-width: 1360px) {
  .crd-kpi-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}

@media (max-width: 768px) {
  .crd-kpi-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 520px) {
  .crd-kpi-grid {
    grid-template-columns: 1fr;
  }
}
</style>

<style>
.crd-warehouse-select .vs__dropdown-toggle {
  background: #ffffff !important;
  border: 1px solid rgba(255, 255, 255, 0.35) !important;
  border-radius: 8px;
  min-height: 36px;
}
.crd-warehouse-select .vs__selected,
.crd-warehouse-select .vs__search {
  color: #1f2937 !important;
  font-size: 0.85rem;
}
.crd-warehouse-select .vs__dropdown-menu {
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
.crd-warehouse-select .vs__dropdown-option {
  color: #1f2937 !important;
  white-space: normal !important;
  word-break: break-word;
  line-height: 1.35;
  padding: 8px 12px !important;
  font-size: 0.85rem;
}
.crd-warehouse-select .vs__dropdown-option--highlight {
  background: #1e3a8a !important;
  color: #ffffff !important;
}
</style>
