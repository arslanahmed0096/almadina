<template>
  <div class="main-content">
    <breadcumb :page="'Supplier-Wise Sales Report'" :folder="'Reports'" />

    <!-- Top KPI Summary Cards -->
    <b-row class="mb-3">
      <b-col xl="3" md="6" class="mb-2">
        <div class="swsr-kpi">
          <div class="swsr-kpi-label">Suppliers with Sales</div>
          <div class="swsr-kpi-val text-primary">{{ summary.suppliers_count.toLocaleString() }}</div>
          <div class="swsr-kpi-sub">{{ summary.lines_count.toLocaleString() }} sold line item(s)</div>
        </div>
      </b-col>
      <b-col xl="3" md="6" class="mb-2">
        <div class="swsr-kpi">
          <div class="swsr-kpi-label">Customers Buying</div>
          <div class="swsr-kpi-val" style="color: #0f766e;">{{ summary.customers_count.toLocaleString() }}</div>
          <div class="swsr-kpi-sub">Distinct customers in selection</div>
        </div>
      </b-col>
      <b-col xl="3" md="6" class="mb-2">
        <div class="swsr-kpi">
          <div class="swsr-kpi-label">Total Units Sold</div>
          <div class="swsr-kpi-val" style="color: #b45309;">{{ formatQty(summary.total_qty) }}</div>
          <div class="swsr-kpi-sub">Across filtered suppliers &amp; categories</div>
        </div>
      </b-col>
      <b-col xl="3" md="6" class="mb-2">
        <div class="swsr-kpi">
          <div class="swsr-kpi-label">Total Sales Value</div>
          <div class="swsr-kpi-val text-success">{{ currency }} {{ formatMoney(summary.total_sales) }}</div>
          <div class="swsr-kpi-sub">{{ activePeriodLabel }}</div>
        </div>
      </b-col>
    </b-row>

    <!-- Filters Bar -->
    <b-card class="shadow-sm border-0 mb-3">
      <b-row class="align-items-end">
        <b-col lg="3" md="6" class="mb-2">
          <label class="small text-muted mb-1">Supplier</label>
          <v-select
            v-model="filters.provider_id"
            :reduce="o => o.value"
            :options="providerOptions"
            :clearable="true"
            placeholder="All Suppliers"
            @input="fetchReport(1)"
          />
        </b-col>

        <b-col lg="3" md="6" class="mb-2">
          <label class="small text-muted mb-1">Category</label>
          <v-select
            v-model="filters.category_id"
            :reduce="o => o.value"
            :options="categoryOptions"
            :clearable="true"
            placeholder="All Categories"
            @input="fetchReport(1)"
          />
        </b-col>

        <b-col lg="3" md="6" class="mb-2">
          <label class="small text-muted mb-1">Warehouse / Branch</label>
          <v-select
            v-model="filters.warehouse_id"
            :reduce="o => o.value"
            :options="warehouseOptions"
            :clearable="warehouses.length > 1"
            placeholder="All Branches"
            @input="fetchReport(1)"
          />
        </b-col>

        <b-col lg="3" md="6" class="mb-2">
          <label class="small text-muted mb-1">Date Range</label>
          <div class="swsr-date-box">
            <date-range-picker
              v-model="dateRange"
              :locale-data="locale"
              :ranges="datePickerRanges"
              :autoApply="true"
              :showDropdowns="true"
              :opens="'left'"
              @update="onDateRangeUpdate"
            >
              <template v-slot:input="picker">
                <button type="button" class="btn btn-outline-secondary btn-sm btn-block text-left d-flex align-items-center justify-content-between">
                  <span v-if="filters.all_time">All Time</span>
                  <span v-else>{{ formatIsoDate(picker.startDate) }} - {{ formatIsoDate(picker.endDate) }}</span>
                  <lucide-icon name="calendar-days" />
                </button>
              </template>
            </date-range-picker>
          </div>
        </b-col>
      </b-row>

      <div class="d-flex flex-wrap align-items-center justify-content-between mt-2 pt-2 border-top" style="gap: 10px;">
        <div class="d-flex flex-wrap align-items-center" style="gap: 8px;">
          <b-form-input
            v-model="filters.search"
            size="sm"
            placeholder="Search supplier, customer, phone, product, category, ref..."
            style="width: 310px;"
            @input="onSearchInput"
          />
          <div class="btn-group btn-group-sm">
            <button
              type="button"
              :class="['btn', periodPreset === 'today' ? 'btn-primary' : 'btn-outline-primary']"
              @click="applyPreset('today')"
            >Today</button>
            <button
              type="button"
              :class="['btn', periodPreset === 'month' ? 'btn-primary' : 'btn-outline-primary']"
              @click="applyPreset('month')"
            >This Month</button>
            <button
              type="button"
              :class="['btn', periodPreset === 'all' ? 'btn-primary' : 'btn-outline-primary']"
              @click="applyPreset('all')"
            >All Time</button>
          </div>
        </div>

        <div class="d-flex flex-wrap align-items-center" style="gap: 8px;">
          <b-button size="sm" variant="outline-secondary" @click="toggleExpandAll">
            {{ allExpanded ? 'Collapse All' : 'Expand All Details' }}
          </b-button>
          <b-button size="sm" variant="outline-success" :disabled="!suppliers.length" @click="exportCsv">
            Export CSV
          </b-button>
          <b-form-select
            v-model="perPage"
            size="sm"
            :options="[
              { value: 10, text: 'Show 10' },
              { value: 25, text: 'Show 25' },
              { value: 50, text: 'Show 50' },
              { value: 100, text: 'Show 100' }
            ]"
            style="width: 105px;"
            @change="fetchReport(1)"
          />
        </div>
      </div>
    </b-card>

    <!-- Supplier-Wise Expandable Accordion List -->
    <b-card class="shadow-sm border-0 p-0 overflow-hidden" no-body>
      <div v-if="loading" class="text-center py-5 text-muted">
        <div class="spinner spinner-primary mr-2"></div>
        Loading supplier-wise sales report...
      </div>

      <div v-else-if="!suppliers.length" class="text-center py-5 text-muted">
        No supplier-wise sales found for the selected filters.
      </div>

      <div v-else>
        <div
          v-for="sup in suppliers"
          :key="'sup-' + (sup.supplier_id === null ? 'unlinked' : sup.supplier_id)"
          class="border-bottom"
        >
          <!-- Supplier Summary Row (matches Supplier Aging expandable style) -->
          <div
            class="swsr-supplier-row d-flex flex-wrap align-items-center justify-content-between px-3 py-3"
            :class="{ 'is-expanded': isExpanded(sup) }"
            @click="toggleSupplier(sup)"
          >
            <div class="d-flex align-items-start" style="min-width: 260px; flex: 1;">
              <span class="mr-2 text-muted font-weight-bold" style="width: 18px;">
                {{ isExpanded(sup) ? '▾' : '▸' }}
              </span>
              <div>
                <div class="font-weight-bold" style="color: #111827; font-size: 0.96rem;">
                  {{ sup.supplier_name }}
                </div>
                <div class="small text-muted">
                  <span v-if="sup.supplier_phone">{{ sup.supplier_phone }} · </span>
                  <span v-if="sup.supplier_city">{{ sup.supplier_city }} · </span>
                  <span>{{ sup.customers_count }} customer(s) · {{ sup.invoices_count }} invoice(s)</span>
                </div>
                <div class="mt-1 d-flex flex-wrap" style="gap: 5px;">
                  <span
                    v-for="cat in sup.categories.slice(0, 4)"
                    :key="cat"
                    class="swsr-cat-pill"
                  >
                    {{ cat }}
                  </span>
                  <span v-if="sup.categories.length > 4" class="swsr-more-pill">
                    +{{ sup.categories.length - 4 }} more
                  </span>
                </div>
              </div>
            </div>

            <div class="d-flex flex-wrap align-items-center my-1" style="gap: 6px;">
              <span
                v-for="br in sup.branches.slice(0, 2)"
                :key="br"
                class="swsr-branch-pill"
              >
                {{ br }}
              </span>
              <span v-if="sup.branches.length > 2" class="swsr-more-pill">
                +{{ sup.branches.length - 2 }} branch(es)
              </span>
            </div>

            <div class="d-flex align-items-center ml-md-3" style="gap: 18px;">
              <div class="text-right">
                <div class="small text-muted">Units Sold</div>
                <div class="font-weight-bold" style="color: #b45309;">{{ formatQty(sup.total_qty) }}</div>
              </div>
              <div class="text-right" style="min-width: 130px;">
                <div class="small text-muted">Total Sales</div>
                <div class="font-weight-bold text-success" style="font-size: 1rem;">
                  {{ currency }} {{ formatMoney(sup.total_sales) }}
                </div>
              </div>
              <b-button
                size="sm"
                :variant="isExpanded(sup) ? 'outline-primary' : 'primary'"
                @click.stop="toggleSupplier(sup)"
              >
                {{ isExpanded(sup) ? 'Hide' : 'Details' }}
              </b-button>
            </div>
          </div>

          <!-- Expanded Customer & Product Details Table -->
          <div v-if="isExpanded(sup)" class="px-3 pb-3 pt-2" style="background: #f8fafc;">
            <div class="table-responsive bg-white rounded border">
              <table class="table table-sm table-hover table-bordered mb-0 align-middle">
                <thead style="background: #f1f5f9; color: #1e293b;">
                  <tr>
                    <th>Sale Ref &amp; Date</th>
                    <th>Branch</th>
                    <th>Customer Details</th>
                    <th>Product Details</th>
                    <th>Category / Brand</th>
                    <th class="text-center">Qty</th>
                    <th class="text-right">Unit Price</th>
                    <th class="text-right">Line Total</th>
                    <th class="text-center">Payment</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="line in sup.lines" :key="line.detail_id">
                    <td class="small text-nowrap">
                      <router-link :to="'/app/sales/detail/' + line.sale_id" class="font-weight-bold" style="color: #4f46e5;">
                        {{ line.sale_ref }}
                      </router-link>
                      <div class="text-muted">{{ line.sale_date }}</div>
                    </td>
                    <td class="small">{{ line.warehouse_name }}</td>
                    <td class="small">
                      <router-link :to="'/app/People/customers/' + line.client_id + '/ledger'" class="font-weight-bold" style="color: #111827;">
                        {{ line.client_name }}
                      </router-link>
                      <div class="text-muted">
                        <span v-if="line.client_code">{{ line.client_code }}</span>
                        <span v-if="line.client_phone"> · {{ line.client_phone }}</span>
                        <span v-if="line.client_city"> · {{ line.client_city }}</span>
                      </div>
                    </td>
                    <td class="small">
                      <div class="font-weight-bold" style="color: #111827;">{{ line.product_name }}</div>
                      <div class="mt-1">
                        <span class="swsr-code-pill">{{ line.product_code }}</span>
                        <span v-if="line.variant_name" class="text-muted ml-1">· {{ line.variant_name }}</span>
                        <span v-if="line.imei_number" class="text-muted ml-1">· IMEI: {{ line.imei_number }}</span>
                      </div>
                    </td>
                    <td class="small">
                      <span class="swsr-cat-pill">{{ line.category_name }}</span>
                      <div class="mt-1 font-weight-bold" style="color: #374151; font-size: 0.78rem;">{{ line.brand_name }}</div>
                    </td>
                    <td class="text-center font-weight-bold">{{ formatQty(line.quantity) }}</td>
                    <td class="text-right small">{{ currency }} {{ formatMoney(line.unit_price) }}</td>
                    <td class="text-right font-weight-bold" style="color: #111827;">
                      {{ currency }} {{ formatMoney(line.line_total) }}
                    </td>
                    <td class="text-center">
                      <span v-if="line.payment_status === 'paid'" class="badge badge-success">Paid</span>
                      <span v-else-if="line.payment_status === 'partial'" class="badge badge-warning">Partial</span>
                      <span v-else class="badge badge-danger">Unpaid</span>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>

      <!-- Centered Pagination Footer -->
      <div
        v-if="meta.total > 0"
        class="d-flex flex-wrap align-items-center justify-content-between px-3 py-3 border-top"
        style="background: #ffffff; gap: 10px;"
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
            @change="fetchReport"
          />
        </div>
        <div style="width: 140px;" class="d-none d-md-block"></div>
      </div>
    </b-card>
  </div>
</template>

<script>
import { mapGetters } from "vuex";
import DateRangePicker from "vue2-daterange-picker";
import "vue2-daterange-picker/dist/vue2-daterange-picker.css";
import NProgress from "nprogress";

export default {
  metaInfo: {
    title: "Supplier-Wise Sales Report"
  },
  components: {
    DateRangePicker
  },
  data() {
    const today = new Date();
    const startOfMonth = new Date(today.getFullYear(), today.getMonth(), 1);
    const last30 = new Date(today);
    last30.setDate(today.getDate() - 29);

    return {
      loading: false,
      periodPreset: "month",
      perPage: 10,
      searchTimer: null,
      expandedKeys: {},
      dateRange: {
        startDate: startOfMonth,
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
        "This Month": [startOfMonth, today],
        "Last 30 Days": [last30, today]
      },
      filters: {
        provider_id: null,
        category_id: null,
        warehouse_id: null,
        search: "",
        all_time: false
      },
      summary: {
        suppliers_count: 0,
        customers_count: 0,
        lines_count: 0,
        total_qty: 0,
        total_sales: 0
      },
      suppliers: [],
      warehouses: [],
      categories: [],
      providers: [],
      meta: {
        current_page: 1,
        last_page: 1,
        per_page: 10,
        total: 0
      }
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
    categoryOptions() {
      return (this.categories || []).map(c => ({ label: c.name, value: c.id }));
    },
    providerOptions() {
      const opts = (this.providers || []).map(p => ({ label: p.name, value: p.id }));
      opts.push({ label: "(No Supplier Linked)", value: "unlinked" });
      return opts;
    },
    allExpanded() {
      if (!this.suppliers.length) return false;
      return this.suppliers.every(s => this.isExpanded(s));
    },
    activePeriodLabel() {
      if (this.filters.all_time) return "All Time";
      return `${this.formatIsoDate(this.dateRange.startDate)} to ${this.formatIsoDate(this.dateRange.endDate)}`;
    }
  },
  created() {
    this.fetchReport(1);
  },
  methods: {
    supplierKey(sup) {
      return sup.supplier_id === null ? "unlinked" : String(sup.supplier_id);
    },
    isExpanded(sup) {
      return !!this.expandedKeys[this.supplierKey(sup)];
    },
    toggleSupplier(sup) {
      const k = this.supplierKey(sup);
      this.$set(this.expandedKeys, k, !this.expandedKeys[k]);
    },
    toggleExpandAll() {
      const expand = !this.allExpanded;
      const next = {};
      if (expand) {
        this.suppliers.forEach(s => {
          next[this.supplierKey(s)] = true;
        });
      }
      this.expandedKeys = next;
    },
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
      return Number(val || 0).toLocaleString("en-US", {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
      });
    },
    formatQty(val) {
      const n = Number(val || 0);
      return Number.isInteger(n) ? n.toLocaleString("en-US") : n.toFixed(2);
    },
    applyPreset(preset) {
      this.periodPreset = preset;
      const today = new Date();
      if (preset === "today") {
        this.filters.all_time = false;
        this.dateRange = { startDate: today, endDate: today };
      } else if (preset === "month") {
        this.filters.all_time = false;
        this.dateRange = {
          startDate: new Date(today.getFullYear(), today.getMonth(), 1),
          endDate: today
        };
      } else {
        this.filters.all_time = true;
      }
      this.fetchReport(1);
    },
    onDateRangeUpdate() {
      this.filters.all_time = false;
      this.periodPreset = "custom";
      this.fetchReport(1);
    },
    onSearchInput() {
      clearTimeout(this.searchTimer);
      this.searchTimer = setTimeout(() => {
        this.fetchReport(1);
      }, 350);
    },
    fetchReport(page = 1) {
      this.loading = true;
      NProgress.start();
      axios
        .get("report/supplier-wise-sales", {
          params: {
            from: this.filters.all_time ? undefined : this.formatIsoDate(this.dateRange.startDate),
            to: this.filters.all_time ? undefined : this.formatIsoDate(this.dateRange.endDate),
            all_time: this.filters.all_time ? "1" : "0",
            provider_id: this.filters.provider_id || undefined,
            category_id: this.filters.category_id || undefined,
            warehouse_id: this.filters.warehouse_id || undefined,
            search: this.filters.search || undefined,
            per_page: this.perPage,
            page
          }
        })
        .then(res => {
          const d = res.data || {};
          this.summary = d.summary || this.summary;
          this.suppliers = d.suppliers || [];
          this.meta = d.meta || this.meta;
          this.warehouses = d.warehouses || [];
          this.categories = d.categories || [];
          this.providers = d.providers || [];
          // Auto-expand the first supplier row for immediate visibility
          if (this.suppliers.length && Object.keys(this.expandedKeys).length === 0) {
            this.expandedKeys = { [this.supplierKey(this.suppliers[0])]: true };
          }
        })
        .catch(() => {
          this.$root.$bvToast.toast("Failed to load Supplier-Wise Sales Report.", {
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
    exportCsv() {
      const headers = [
        "Supplier",
        "Sale Ref",
        "Date",
        "Branch",
        "Customer Name",
        "Customer Code",
        "Customer Phone",
        "Customer City",
        "Product Code",
        "Product Name",
        "Category",
        "Brand",
        "Qty",
        "Unit Price",
        "Line Total",
        "Payment Status"
      ];
      const rows = [headers];
      this.suppliers.forEach(sup => {
        (sup.lines || []).forEach(l => {
          rows.push([
            sup.supplier_name,
            l.sale_ref,
            l.sale_date,
            l.warehouse_name,
            l.client_name,
            l.client_code,
            l.client_phone,
            l.client_city,
            l.product_code,
            l.product_name,
            l.category_name,
            l.brand_name,
            l.quantity,
            l.unit_price,
            l.line_total,
            l.payment_status
          ]);
        });
      });

      const csv = rows
        .map(r => r.map(v => `"${String(v == null ? "" : v).replace(/"/g, '""')}"`).join(","))
        .join("\n");
      const blob = new Blob([csv], { type: "text/csv;charset=utf-8;" });
      const url = URL.createObjectURL(blob);
      const a = document.createElement("a");
      a.href = url;
      a.download = `supplier_wise_sales_${this.formatIsoDate(new Date())}.csv`;
      a.click();
      URL.revokeObjectURL(url);
    }
  }
};
</script>

<style scoped>
.swsr-kpi {
  background: #ffffff;
  border: 1px solid #e2e8f0;
  border-radius: 12px;
  padding: 16px 18px;
  height: 100%;
  box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
}
.swsr-kpi-label {
  font-size: 0.8rem;
  color: #64748b;
  font-weight: 600;
}
.swsr-kpi-val {
  font-size: 1.3rem;
  font-weight: 700;
  margin-top: 4px;
}
.swsr-kpi-sub {
  font-size: 0.75rem;
  color: #6b7280;
  margin-top: 2px;
}
.swsr-supplier-row {
  cursor: pointer;
  background: #ffffff;
  transition: background 0.15s ease;
}
.swsr-supplier-row:hover {
  background: #f8fafc;
}
.swsr-supplier-row.is-expanded {
  background: #fefce8;
}
.swsr-cat-pill {
  display: inline-block;
  background: #eef2ff;
  color: #3730a3;
  border: 1px solid #c7d2fe;
  border-radius: 5px;
  padding: 2px 8px;
  font-size: 0.73rem;
  font-weight: 600;
  line-height: 1.35;
}
.swsr-branch-pill {
  display: inline-block;
  background: #ffffff;
  color: #1e293b;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  padding: 3px 10px;
  font-size: 0.76rem;
  font-weight: 600;
  line-height: 1.35;
}
.swsr-more-pill {
  display: inline-block;
  background: #f1f5f9;
  color: #334155;
  border: 1px solid #cbd5e1;
  border-radius: 5px;
  padding: 2px 8px;
  font-size: 0.73rem;
  font-weight: 600;
  line-height: 1.35;
}
.swsr-code-pill {
  display: inline-block;
  background: #f1f5f9;
  color: #1e293b;
  border: 1px solid #cbd5e1;
  border-radius: 4px;
  padding: 1px 6px;
  font-size: 0.75rem;
  font-weight: 600;
  font-family: monospace;
}
</style>

<style>
.swsr-date-box .vue-daterange-picker {
  width: 100%;
}
.swsr-date-box .reportrange-text {
  background: transparent !important;
  border: 0 !important;
  padding: 0 !important;
}
</style>
