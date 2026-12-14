<template>
  <div class="main-content">
    <!-- Purple Header Banner matching Main Dashboard -->
    <div class="cbd-header mb-4">
      <div class="row align-items-center">
        <div class="col-lg-4 col-md-5 mb-2 mb-md-0">
          <h2 class="mb-1 text-white font-weight-bold" style="font-size: 1.5rem;">
            Customer Balance Dashboard
          </h2>
          <p class="mb-0" style="color: rgba(255, 255, 255, 0.85); font-size: 0.9rem;">
            Live customer receivables, daily dues &amp; salesman-wise credit tracking
          </p>
        </div>

        <div class="col-lg-8 col-md-7">
          <div class="d-flex align-items-center justify-content-md-end flex-wrap" style="gap: 10px;">
            <!-- Warehouse Filter -->
            <div style="min-width: 220px;">
              <v-select
                v-model="warehouse_id"
                :reduce="option => option.value"
                :options="warehouseOptions"
                :clearable="warehouses.length > 1"
                placeholder="Filter by warehouse"
                class="cbd-warehouse-select"
                @input="fetchDashboard"
              />
            </div>

            <!-- Daily / Monthly Quick Switch -->
            <div class="cbd-period-group" role="group" aria-label="Period">
              <button
                type="button"
                :class="['cbd-period-btn', { active: periodMode === 'daily' }]"
                @click="setPeriodMode('daily')"
              >
                Daily
              </button>
              <button
                type="button"
                :class="['cbd-period-btn', { active: periodMode === 'monthly' }]"
                @click="setPeriodMode('monthly')"
              >
                Monthly
              </button>
            </div>

            <!-- Date Range Picker (same component as Main Dashboard) -->
            <div class="cbd-date-wrapper">
              <date-range-picker
                v-model="dateRange"
                :locale-data="locale"
                :ranges="datePickerRanges"
                :autoApply="true"
                :showDropdowns="true"
                :opens="'left'"
                :drops="'down'"
                @update="onDateRangeUpdate"
              >
                <template v-slot:input="picker">
                  <button type="button" class="cbd-date-btn">
                    <lucide-icon class="mr-2" name="calendar-days" />
                    <span>{{ formatIsoDate(picker.startDate) }} - {{ formatIsoDate(picker.endDate) }}</span>
                  </button>
                </template>
              </date-range-picker>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div v-if="loading && !loadedOnce" class="text-center py-5">
      <div class="spinner spinner-primary mr-2"></div>
      <span class="text-muted">Loading customer balance dashboard...</span>
    </div>

    <template v-else>
      <!-- Top KPI Widgets -->
      <b-row class="mb-4">
        <b-col xl="3" md="6" class="mb-3">
          <div class="cbd-kpi-card">
            <div class="cbd-kpi-icon" style="background: #6d28d9;">
              <lucide-icon name="wallet" />
            </div>
            <div class="cbd-kpi-body">
              <div class="cbd-kpi-label">Total Balance of Customers</div>
              <div class="cbd-kpi-value">{{ currency }} {{ formatMoney(widgets.total_customer_balance) }}</div>
              <div class="cbd-kpi-sub">
                {{ widgets.customers_with_balance_count }} customer(s) with balance
              </div>
            </div>
          </div>
        </b-col>

        <b-col xl="3" md="6" class="mb-3">
          <div class="cbd-kpi-card">
            <div class="cbd-kpi-icon" style="background: #ef4444;">
              <lucide-icon name="clock" />
            </div>
            <div class="cbd-kpi-body">
              <div class="cbd-kpi-label">
                {{ filters.is_single_day ? "Today's Due Amount" : "Due Amount (Selected Dates)" }}
              </div>
              <div class="cbd-kpi-value text-danger">
                {{ currency }} {{ formatMoney(widgets.todays_due_amount) }}
              </div>
              <div class="cbd-kpi-sub">
                {{ widgets.todays_due_count }} due invoice(s) · Overdue:
                <strong class="text-danger">{{ currency }} {{ formatMoney(widgets.overdue_amount) }}</strong>
              </div>
            </div>
          </div>
        </b-col>

        <b-col xl="3" md="6" class="mb-3">
          <div class="cbd-kpi-card">
            <div class="cbd-kpi-icon" style="background: #f59e0b;">
              <lucide-icon name="credit-card" />
            </div>
            <div class="cbd-kpi-body">
              <div class="cbd-kpi-label">
                {{ filters.is_single_day ? "Today's Balance (New Credit)" : "Balance Added (Selected Dates)" }}
              </div>
              <div class="cbd-kpi-value" style="color: #b45309;">
                {{ currency }} {{ formatMoney(widgets.todays_balance) }}
              </div>
              <div class="cbd-kpi-sub">
                {{ widgets.todays_credit_sales_count }} credit sale(s) in range
              </div>
            </div>
          </div>
        </b-col>

        <b-col xl="3" md="6" class="mb-3">
          <div class="cbd-kpi-card">
            <div class="cbd-kpi-icon" style="background: #10b981;">
              <lucide-icon name="check-circle" />
            </div>
            <div class="cbd-kpi-body">
              <div class="cbd-kpi-label">
                {{ filters.is_single_day ? "Today's Collected" : "Collected (Selected Dates)" }}
              </div>
              <div class="cbd-kpi-value text-success">
                {{ currency }} {{ formatMoney(widgets.todays_collected) }}
              </div>
              <div class="cbd-kpi-sub">
                {{ widgets.todays_collected_count }} payment receipt(s)
              </div>
            </div>
          </div>
        </b-col>
      </b-row>

      <!-- Section 1: Customers Having Most Balance -->
      <b-card class="shadow-sm border-0 mb-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between mb-3" style="gap: 10px;">
          <div>
            <h5 class="mb-0 font-weight-bold" style="color: #111827;">
              Customers Having Most Balance
            </h5>
            <small class="text-muted">
              Sorted from highest to lowest outstanding balance ({{ topCustomersTotal }} total)
            </small>
          </div>
          <div class="d-flex align-items-center flex-wrap" style="gap: 8px;">
            <b-form-input
              v-model="customerSearch"
              size="sm"
              placeholder="Search customer, phone, code..."
              style="width: 240px;"
              @input="onCustomerSearchInput"
            />
            <b-form-select
              v-model="customerLimit"
              size="sm"
              :options="[
                { value: 25, text: 'Top 25' },
                { value: 50, text: 'Top 50' },
                { value: 100, text: 'Top 100' }
              ]"
              style="width: 110px;"
              @change="fetchDashboard"
            />
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover table-bordered table-sm mb-0 align-middle">
            <thead style="background: #f8f9fc; color: #1f2937;">
              <tr>
                <th style="width: 48px;" class="text-center">#</th>
                <th>Customer</th>
                <th>Phone</th>
                <th class="text-right">Opening Balance</th>
                <th class="text-right">Invoice Due</th>
                <th class="text-right">Due (Selected)</th>
                <th class="text-right">Overdue</th>
                <th class="text-right">Total Balance</th>
                <th class="text-center" style="width: 110px;">Action</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="!topCustomers.length">
                <td colspan="9" class="text-center text-muted py-4">
                  No customers with outstanding balance found.
                </td>
              </tr>
              <tr v-for="(c, idx) in topCustomers" :key="c.id">
                <td class="text-center text-muted font-weight-bold">{{ idx + 1 }}</td>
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
                    <span v-if="c.unpaid_invoices_count > 0">
                      · {{ c.unpaid_invoices_count }} unpaid invoice(s)
                    </span>
                  </div>
                </td>
                <td class="small">{{ c.phone || '-' }}</td>
                <td class="text-right">{{ formatMoney(c.opening_balance) }}</td>
                <td class="text-right">{{ formatMoney(c.invoice_due) }}</td>
                <td class="text-right">
                  <span v-if="c.due_today > 0" class="font-weight-bold text-warning">
                    {{ formatMoney(c.due_today) }}
                  </span>
                  <span v-else class="text-muted">-</span>
                </td>
                <td class="text-right">
                  <span v-if="c.overdue_amount > 0" class="badge badge-danger px-2 py-1">
                    {{ formatMoney(c.overdue_amount) }}
                  </span>
                  <span v-else class="text-muted">-</span>
                </td>
                <td class="text-right font-weight-bold" style="color: #111827;">
                  {{ currency }} {{ formatMoney(c.total_due) }}
                </td>
                <td class="text-center">
                  <router-link
                    :to="'/app/People/customers/' + c.id + '/ledger'"
                    class="btn btn-outline-primary btn-sm py-0 px-2"
                  >
                    Ledger
                  </router-link>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </b-card>

      <!-- Section 2: SALESMAN-WISE — who collected and who gave credit -->
      <b-card class="shadow-sm border-0 mb-4 p-0 overflow-hidden" no-body>
        <div class="cbd-salesman-banner">
          SALESMAN-WISE — who collected and who gave credit
          <span class="small font-weight-normal ml-2" style="opacity: 0.85;">
            (Click any salesman to view their unpaid credit invoices)
          </span>
        </div>

        <div class="table-responsive">
          <table class="table table-hover table-bordered table-sm mb-0 cbd-salesman-table">
            <thead>
              <tr>
                <th>Salesman</th>
                <th class="text-right">Collected<br /><small class="font-weight-normal">(report date)</small></th>
                <th class="text-right">New Credit<br /><small class="font-weight-normal">(report date)</small></th>
                <th class="text-right">Collected<br /><small class="font-weight-normal">(this month)</small></th>
                <th class="text-right">New Credit<br /><small class="font-weight-normal">(this month)</small></th>
                <th class="text-right">Collected<br /><small class="font-weight-normal">(total)</small></th>
                <th class="text-right">New Credit<br /><small class="font-weight-normal">(total)</small></th>
                <th class="text-right">Remaining<br /><small class="font-weight-normal">Balance</small></th>
                <th class="text-center">Entries<br /><small class="font-weight-normal">(total)</small></th>
                <th class="text-right">Share of<br /><small class="font-weight-normal">New Credit</small></th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="!salesmanReport.rows.length">
                <td colspan="10" class="text-center text-muted py-4">
                  No salesman credit or collection entries found.
                </td>
              </tr>
              <tr
                v-for="(row, idx) in salesmanReport.rows"
                :key="'sm-' + idx"
                class="cbd-clickable-row"
                @click="openSalesmanDetails(row)"
              >
                <td :class="row.salesman_id === null ? 'font-italic text-muted' : 'font-weight-bold'">
                  {{ row.salesman_name }}
                </td>
                <td class="text-right">
                  <span v-if="row.collected_report_date > 0" class="font-weight-bold" style="color: #15803d;">
                    {{ formatWhole(row.collected_report_date) }}
                  </span>
                  <span v-else class="text-muted">-</span>
                </td>
                <td class="text-right">
                  <span v-if="row.new_credit_report_date > 0" class="font-weight-bold" style="color: #b91c1c;">
                    {{ formatWhole(row.new_credit_report_date) }}
                  </span>
                  <span v-else class="text-muted">-</span>
                </td>
                <td class="text-right">
                  {{ row.collected_this_month > 0 ? formatWhole(row.collected_this_month) : '-' }}
                </td>
                <td class="text-right">
                  {{ row.new_credit_this_month > 0 ? formatWhole(row.new_credit_this_month) : '-' }}
                </td>
                <td class="text-right">
                  {{ row.collected_total > 0 ? formatWhole(row.collected_total) : '-' }}
                </td>
                <td class="text-right">
                  {{ row.new_credit_total > 0 ? formatWhole(row.new_credit_total) : '-' }}
                </td>
                <td class="text-right font-weight-bold" style="color: #1e3a8a;">
                  {{ row.outstanding_balance > 0 ? formatWhole(row.outstanding_balance) : '-' }}
                </td>
                <td class="text-center">
                  {{ row.entries_total > 0 ? row.entries_total.toLocaleString() : '-' }}
                </td>
                <td class="text-right">
                  {{ row.new_credit_total > 0 ? Number(row.share_of_new_credit).toFixed(1) + '%' : '-' }}
                </td>
              </tr>
            </tbody>
            <tfoot v-if="salesmanReport.rows.length">
              <tr style="background: #f1f5f9; font-weight: 700; color: #111827;">
                <td>TOTAL</td>
                <td class="text-right">{{ formatWhole(salesmanReport.totals.collected_report_date) }}</td>
                <td class="text-right">{{ formatWhole(salesmanReport.totals.new_credit_report_date) }}</td>
                <td class="text-right">{{ formatWhole(salesmanReport.totals.collected_this_month) }}</td>
                <td class="text-right">{{ formatWhole(salesmanReport.totals.new_credit_this_month) }}</td>
                <td class="text-right">{{ formatWhole(salesmanReport.totals.collected_total) }}</td>
                <td class="text-right">{{ formatWhole(salesmanReport.totals.new_credit_total) }}</td>
                <td class="text-right">{{ formatWhole(salesmanReport.totals.outstanding_balance) }}</td>
                <td class="text-center">{{ (salesmanReport.totals.entries_total || 0).toLocaleString() }}</td>
                <td class="text-right">100.0%</td>
              </tr>
            </tfoot>
          </table>
        </div>
      </b-card>
    </template>

    <!-- Salesman Credit Details Modal -->
    <b-modal
      id="Salesman_Credit_Modal"
      size="lg"
      hide-footer
      :title="selectedSalesman ? 'Credit Balance Details — ' + selectedSalesman.salesman_name : 'Salesman Credit Details'"
    >
      <div v-if="salesmanDetailsLoading" class="text-center py-4 text-muted">
        Loading credit invoices...
      </div>
      <div v-else>
        <div
          class="d-flex justify-content-between align-items-center p-2 px-3 rounded border mb-3"
          style="background: #f8f9fc; border-color: #e2e8f0 !important; color: #1f2937;"
        >
          <span class="small font-weight-bold">
            Unpaid Credit Invoices ({{ salesmanDetails.length }})
          </span>
          <span class="font-weight-bold text-danger">
            Total Remaining: {{ currency }} {{ formatMoney(salesmanDetailsTotal) }}
          </span>
        </div>

        <div class="table-responsive" style="max-height: 420px; overflow-y: auto;">
          <table class="table table-sm table-bordered table-hover mb-0">
            <thead style="background: #f8f9fc; color: #1f2937;">
              <tr>
                <th>Ref</th>
                <th>Date</th>
                <th>Due Date</th>
                <th>Customer</th>
                <th class="text-right">Total</th>
                <th class="text-right">Paid</th>
                <th class="text-right">Balance</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="!salesmanDetails.length">
                <td colspan="7" class="text-center text-muted py-4">
                  No remaining unpaid credit invoices for this salesman.
                </td>
              </tr>
              <tr v-for="inv in salesmanDetails" :key="inv.id">
                <td>
                  <router-link :to="'/app/sales/detail/' + inv.id" class="font-weight-bold">
                    {{ inv.Ref }}
                  </router-link>
                </td>
                <td class="small">{{ inv.date }}</td>
                <td class="small">{{ inv.credit_due_date || '-' }}</td>
                <td>
                  <router-link :to="'/app/People/customers/' + inv.client_id + '/ledger'">
                    {{ inv.client_name }}
                  </router-link>
                  <div class="small text-muted" v-if="inv.client_phone">{{ inv.client_phone }}</div>
                </td>
                <td class="text-right">{{ formatMoney(inv.GrandTotal) }}</td>
                <td class="text-right text-success">{{ formatMoney(inv.paid_amount) }}</td>
                <td class="text-right font-weight-bold text-danger">{{ formatMoney(inv.due) }}</td>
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
import DateRangePicker from "vue2-daterange-picker";
import "vue2-daterange-picker/dist/vue2-daterange-picker.css";
import NProgress from "nprogress";

export default {
  metaInfo: {
    title: "Customer Balance Dashboard"
  },
  components: {
    DateRangePicker
  },
  data() {
    const today = new Date();
    const startOfMonth = new Date(today.getFullYear(), today.getMonth(), 1);
    const yesterday = new Date(today);
    yesterday.setDate(today.getDate() - 1);
    const last7 = new Date(today);
    last7.setDate(today.getDate() - 6);
    const last30 = new Date(today);
    last30.setDate(today.getDate() - 29);

    return {
      loading: false,
      loadedOnce: false,
      warehouse_id: null,
      warehouses: [],
      periodMode: "daily",
      customerSearch: "",
      customerLimit: 50,
      searchTimer: null,
      dateRange: {
        startDate: today,
        endDate: today
      },
      locale: {
        Label: "Apply",
        cancelLabel: "Cancel",
        weekLabel: "W",
        customRangeLabel: "Custom Range",
        daysOfWeek: ["Su", "Mo", "Tu", "We", "Th", "Fr", "Sa"],
        monthNames: [
          "Jan", "Feb", "Mar", "Apr", "May", "Jun",
          "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"
        ],
        firstDay: 1
      },
      datePickerRanges: {
        Today: [today, today],
        Yesterday: [yesterday, yesterday],
        "Last 7 Days": [last7, today],
        "Last 30 Days": [last30, today],
        "This Month": [startOfMonth, today]
      },
      filters: {
        from: "",
        to: "",
        warehouse_id: null,
        month_label: "",
        is_single_day: true
      },
      widgets: {
        total_customer_balance: 0,
        total_opening_balance: 0,
        total_invoice_due: 0,
        customers_with_balance_count: 0,
        todays_due_amount: 0,
        todays_due_count: 0,
        overdue_amount: 0,
        overdue_count: 0,
        todays_balance: 0,
        todays_credit_sales_count: 0,
        todays_collected: 0,
        todays_collected_count: 0
      },
      topCustomers: [],
      topCustomersTotal: 0,
      salesmanReport: {
        rows: [],
        totals: {
          collected_report_date: 0,
          new_credit_report_date: 0,
          collected_this_month: 0,
          new_credit_this_month: 0,
          collected_total: 0,
          new_credit_total: 0,
          outstanding_balance: 0,
          entries_total: 0
        }
      },
      selectedSalesman: null,
      salesmanDetailsLoading: false,
      salesmanDetails: [],
      salesmanDetailsTotal: 0
    };
  },
  computed: {
    ...mapGetters(["currentUser"]),
    currency() {
      return (this.currentUser && this.currentUser.currency) || "Rs";
    },
    warehouseOptions() {
      return (this.warehouses || []).map(w => ({
        label: w.name,
        value: w.id
      }));
    }
  },
  created() {
    this.fetchDashboard();
  },
  methods: {
    formatIsoDate(d) {
      if (!d) return "";
      const dt = new Date(d);
      if (isNaN(dt.getTime())) return "";
      const y = dt.getFullYear();
      const m = String(dt.getMonth() + 1).padStart(2, "0");
      const day = String(dt.getDate()).padStart(2, "0");
      return `${y}-${m}-${day}`;
    },
    formatMoney(val) {
      const n = Number(val || 0);
      return n.toLocaleString("en-US", {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
      });
    },
    formatWhole(val) {
      const n = Math.round(Number(val || 0));
      return n.toLocaleString("en-US");
    },
    setPeriodMode(mode) {
      this.periodMode = mode;
      const today = new Date();
      if (mode === "daily") {
        this.dateRange = { startDate: today, endDate: today };
      } else {
        const start = new Date(today.getFullYear(), today.getMonth(), 1);
        this.dateRange = { startDate: start, endDate: today };
      }
      this.fetchDashboard();
    },
    onDateRangeUpdate() {
      const from = this.formatIsoDate(this.dateRange.startDate);
      const to = this.formatIsoDate(this.dateRange.endDate);
      this.periodMode = from === to ? "daily" : "monthly";
      this.fetchDashboard();
    },
    onCustomerSearchInput() {
      clearTimeout(this.searchTimer);
      this.searchTimer = setTimeout(() => {
        this.fetchDashboard();
      }, 350);
    },
    fetchDashboard() {
      this.loading = true;
      NProgress.start();
      const from = this.formatIsoDate(this.dateRange.startDate);
      const to = this.formatIsoDate(this.dateRange.endDate);

      axios
        .get("customer-balance-dashboard", {
          params: {
            from,
            to,
            warehouse_id: this.warehouse_id || undefined,
            customer_search: this.customerSearch || undefined,
            customer_limit: this.customerLimit
          }
        })
        .then(res => {
          const data = res.data || {};
          this.warehouses = data.warehouses || [];
          this.filters = data.filters || this.filters;
          this.widgets = data.widgets || this.widgets;
          this.topCustomers = data.top_customers || [];
          this.topCustomersTotal = data.top_customers_total || 0;
          this.salesmanReport = data.salesman_report || this.salesmanReport;
          this.loadedOnce = true;
        })
        .catch(() => {
          this.$root.$bvToast.toast("Failed to load Customer Balance Dashboard.", {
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
    openSalesmanDetails(row) {
      this.selectedSalesman = row;
      this.salesmanDetails = [];
      this.salesmanDetailsTotal = 0;
      this.salesmanDetailsLoading = true;
      this.$bvModal.show("Salesman_Credit_Modal");

      axios
        .get("customer-balance-dashboard/salesman-details", {
          params: {
            salesman_id: row.salesman_id === null ? "null" : row.salesman_id,
            warehouse_id: this.warehouse_id || undefined
          }
        })
        .then(res => {
          this.salesmanDetails = (res.data && res.data.items) || [];
          this.salesmanDetailsTotal = (res.data && res.data.total_due) || 0;
        })
        .catch(() => {
          this.$root.$bvToast.toast("Failed to load salesman credit invoices.", {
            title: "Error",
            variant: "danger",
            solid: true
          });
        })
        .finally(() => {
          this.salesmanDetailsLoading = false;
        });
    }
  }
};
</script>

<style scoped>
.cbd-header {
  background: linear-gradient(135deg, #6d28d9 0%, #5b21b6 100%);
  border-radius: 14px;
  padding: 20px 24px;
  color: #fff;
  box-shadow: 0 6px 20px rgba(109, 40, 217, 0.22);
}

.cbd-period-group {
  display: inline-flex;
  background: rgba(255, 255, 255, 0.16);
  border-radius: 8px;
  padding: 3px;
}

.cbd-period-btn {
  border: 0;
  background: transparent;
  color: rgba(255, 255, 255, 0.9);
  padding: 6px 14px;
  border-radius: 6px;
  font-size: 0.85rem;
  font-weight: 600;
  cursor: pointer;
}

.cbd-period-btn.active {
  background: #fff;
  color: #5b21b6;
}

.cbd-date-btn {
  display: inline-flex;
  align-items: center;
  background: #ffffff;
  border: 1px solid rgba(255, 255, 255, 0.35);
  color: #1f2937;
  border-radius: 8px;
  padding: 7px 14px;
  font-size: 0.85rem;
  font-weight: 600;
  cursor: pointer;
  white-space: nowrap;
}

.cbd-date-btn:hover {
  background: #f8fafc;
}

.cbd-kpi-card {
  display: flex;
  align-items: center;
  background: #fff;
  border-radius: 12px;
  padding: 18px 20px;
  box-shadow: 0 2px 10px rgba(15, 23, 42, 0.06);
  border: 1px solid #eef2f7;
  height: 100%;
}

.cbd-kpi-icon {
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

.cbd-kpi-body {
  min-width: 0;
}

.cbd-kpi-label {
  font-size: 0.8rem;
  color: #64748b;
  font-weight: 600;
  margin-bottom: 4px;
}

.cbd-kpi-value {
  font-size: 1.25rem;
  font-weight: 700;
  color: #111827;
  line-height: 1.2;
}

.cbd-kpi-sub {
  font-size: 0.75rem;
  color: #6b7280;
  margin-top: 4px;
}

.cbd-salesman-banner {
  background: #0f4c81;
  color: #ffffff;
  font-weight: 700;
  font-size: 0.95rem;
  padding: 11px 16px;
  text-align: center;
  letter-spacing: 0.01em;
}

.cbd-salesman-table thead th {
  background: #f1f5f9;
  color: #1e293b;
  font-weight: 700;
  font-size: 0.82rem;
  vertical-align: middle;
}

.cbd-clickable-row {
  cursor: pointer;
}

.cbd-clickable-row:hover {
  background-color: #f8fafc;
}
</style>

<style>
.cbd-warehouse-select .vs__dropdown-toggle {
  background: #ffffff !important;
  border: 1px solid rgba(255, 255, 255, 0.35) !important;
  border-radius: 8px;
  min-height: 36px;
}
.cbd-warehouse-select .vs__selected,
.cbd-warehouse-select .vs__search {
  color: #1f2937 !important;
  font-size: 0.85rem;
  font-weight: 500;
}
.cbd-warehouse-select .vs__search::placeholder {
  color: #6b7280 !important;
}
.cbd-warehouse-select .vs__open-indicator,
.cbd-warehouse-select .vs__clear {
  fill: #4b5563 !important;
}
.cbd-warehouse-select .vs__dropdown-menu {
  background: #ffffff !important;
  color: #1f2937 !important;
  border: 1px solid #e2e8f0 !important;
  border-radius: 8px;
  min-width: 280px;
  box-shadow: 0 10px 25px rgba(15, 23, 42, 0.14);
  z-index: 1050;
}
.cbd-warehouse-select .vs__dropdown-option {
  color: #1f2937 !important;
  font-size: 0.85rem;
  padding: 8px 12px;
  white-space: normal;
}
.cbd-warehouse-select .vs__dropdown-option--highlight {
  background: #6d28d9 !important;
  color: #ffffff !important;
}
.cbd-date-wrapper .reportrange-text {
  background: transparent !important;
  border: 0 !important;
  padding: 0 !important;
  color: #1f2937 !important;
}
.cbd-date-wrapper .daterangepicker {
  color: #1f2937 !important;
}
</style>
