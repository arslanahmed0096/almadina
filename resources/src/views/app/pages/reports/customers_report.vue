<template>
  <div class="main-content customers-report-page">
    <breadcumb :page="$t('CustomersReport')" :folder="$t('Reports')" />

    <div v-if="isLoading" class="loading_page spinner spinner-primary mr-3"></div>

    <div v-else>
      <!-- Filters Card -->
      <b-card class="mb-3 shadow-sm border-0">
        <b-row class="align-items-end">
          <b-col lg="3" md="6" class="mb-2">
            <label class="small font-weight-semibold text-muted mb-1">Branch</label>
            <v-select
              v-model="filters.warehouse_id"
              :options="warehouses"
              label="name"
              :reduce="w => w.id"
              placeholder="All Branches"
              :clearable="true"
              @input="applyFilters"
            />
          </b-col>

          <b-col lg="3" md="6" class="mb-2">
            <label class="small font-weight-semibold text-muted mb-1">{{ $t('Customer') }}</label>
            <v-select
              v-model="filters.client_id"
              :options="customerOptions"
              label="label"
              :reduce="c => c.id"
              placeholder="All Customers"
              :clearable="true"
              @input="applyFilters"
            />
          </b-col>

          <b-col lg="3" md="6" class="mb-2">
            <label class="small font-weight-semibold text-muted mb-1">Due Balance</label>
            <v-select
              v-model="filters.due_status"
              :options="dueStatusOptions"
              label="label"
              :reduce="o => o.value"
              :clearable="false"
              @input="applyFilters"
            />
          </b-col>

          <b-col lg="3" md="6" class="mb-2">
            <label class="small font-weight-semibold text-muted mb-1">{{ $t('Product') }}</label>
            <v-select
              v-model="filters.product_id"
              :options="productOptions"
              label="label"
              :reduce="p => p.id"
              placeholder="All Products"
              :clearable="true"
              @input="applyFilters"
            />
          </b-col>

          <b-col lg="2" md="6" class="mb-2">
            <label class="small font-weight-semibold text-muted mb-1">Sale Date From</label>
            <b-form-input v-model="filters.sale_from" type="date" size="sm" @change="applyFilters" />
          </b-col>

          <b-col lg="2" md="6" class="mb-2">
            <label class="small font-weight-semibold text-muted mb-1">Sale Date To</label>
            <b-form-input v-model="filters.sale_to" type="date" size="sm" @change="applyFilters" />
          </b-col>

          <b-col lg="2" md="6" class="mb-2">
            <label class="small font-weight-semibold text-muted mb-1">Due Date From</label>
            <b-form-input v-model="filters.due_from" type="date" size="sm" @change="applyFilters" />
          </b-col>

          <b-col lg="2" md="6" class="mb-2">
            <label class="small font-weight-semibold text-muted mb-1">Due Date To</label>
            <b-form-input v-model="filters.due_to" type="date" size="sm" @change="applyFilters" />
          </b-col>

          <b-col lg="4" md="12" class="mb-2 text-lg-right">
            <b-button size="sm" variant="primary" class="mr-2" @click="applyFilters">
              <lucide-icon name="filter" class="mr-1" /> Filter
            </b-button>
            <b-button size="sm" variant="outline-secondary" @click="resetFilters">
              <lucide-icon name="rotate-ccw" class="mr-1" /> Reset
            </b-button>
          </b-col>
        </b-row>
      </b-card>

      <!-- Summary KPI Cards -->
      <b-row class="mb-3">
        <b-col lg="3" sm="6" class="mb-2 mb-lg-0">
          <div class="cr-kpi-card">
            <span class="cr-kpi-label">Customers / Sales</span>
            <h4 class="cr-kpi-value text-primary mb-0">
              {{ summary.total_customers }}
              <small class="text-muted font-weight-normal">({{ summary.total_sales_count }} sales)</small>
            </h4>
          </div>
        </b-col>
        <b-col lg="3" sm="6" class="mb-2 mb-lg-0">
          <div class="cr-kpi-card">
            <span class="cr-kpi-label">Total Sales Amount</span>
            <h4 class="cr-kpi-value text-dark mb-0">{{ formatMoney(summary.total_amount) }}</h4>
          </div>
        </b-col>
        <b-col lg="3" sm="6" class="mb-2 mb-lg-0">
          <div class="cr-kpi-card">
            <span class="cr-kpi-label">Total Paid</span>
            <h4 class="cr-kpi-value text-success mb-0">{{ formatMoney(summary.total_paid) }}</h4>
          </div>
        </b-col>
        <b-col lg="3" sm="6">
          <div class="cr-kpi-card">
            <span class="cr-kpi-label">Total Due Balance</span>
            <h4 class="cr-kpi-value mb-0" :class="summary.total_due > 0 ? 'text-danger' : 'text-success'">
              {{ formatMoney(summary.total_due) }}
            </h4>
          </div>
        </b-col>
      </b-row>

      <!-- Main Tabs Card -->
      <b-card class="wrapper shadow-sm border-0">
        <b-tabs v-model="activeTab" content-class="mt-3" @input="onTabChange">
          <!-- Tab 1: Customers Summary -->
          <b-tab title="Customers Summary">
            <vue-good-table
              mode="remote"
              :columns="columns"
              :totalRows="totalRows"
              :rows="rows"
              :group-options="{
                enabled: true,
                headerPosition: 'bottom'
              }"
              @on-page-change="onPageChange"
              @on-per-page-change="onPerPageChange"
              @on-sort-change="onSortChange"
              @on-search="onSearch"
              :search-options="{
                placeholder: 'Search customer, phone, invoice, product...',
                enabled: true
              }"
              :pagination-options="{
                enabled: true,
                mode: 'records',
                nextLabel: 'next',
                prevLabel: 'prev'
              }"
              styleClass="tableOne table-hover vgt-table mt-2"
            >
              <div slot="table-actions" class="mt-2 mb-3">
                <b-button @click="printSummaryTable()" size="sm" variant="outline-secondary ripple m-1">
                  <lucide-icon name="printer" /> {{ $t("print") }}
                </b-button>
              </div>

              <template slot="table-row" slot-scope="props">
                <span v-if="props.column.field === 'name'">
                  <div class="font-weight-semibold">{{ props.row.name }}</div>
                  <small v-if="props.row.code" class="text-muted">{{ props.row.code }}</small>
                </span>

                <span v-else-if="props.column.field === 'branches'">
                  <div v-if="props.row.branch_list && props.row.branch_list.length" class="d-flex flex-wrap" style="gap: 0.25rem;">
                    <span
                      v-for="b in props.row.branch_list"
                      :key="b"
                      class="badge badge-outline-secondary"
                    >{{ b }}</span>
                  </div>
                  <span v-else class="text-muted">-</span>
                </span>

                <span v-else-if="props.column.field === 'last_sale_date'" class="text-nowrap">
                  {{ props.row.last_sale_date || '-' }}
                </span>

                <span v-else-if="props.column.field === 'total_amount'" class="text-nowrap">
                  {{ formatMoney(props.row.total_amount) }}
                </span>

                <span v-else-if="props.column.field === 'total_paid'" class="text-nowrap text-success">
                  {{ formatMoney(props.row.total_paid) }}
                </span>

                <span
                  v-else-if="props.column.field === 'due'"
                  class="text-nowrap font-weight-bold"
                  :class="Number(props.row.due) > 0 ? 'text-danger' : 'text-muted'"
                >
                  {{ formatMoney(props.row.due) }}
                </span>

                <span v-else-if="props.column.field === 'due_dates'">
                  <div v-if="props.row.due_dates && props.row.due_dates.length" class="d-flex flex-wrap" style="gap: 0.25rem;">
                    <span
                      v-for="d in props.row.due_dates.slice(0, 3)"
                      :key="d"
                      class="badge"
                      :class="dueDateBadgeClass(d)"
                    >{{ d }}</span>
                    <span v-if="props.row.due_dates.length > 3" class="badge badge-light">
                      +{{ props.row.due_dates.length - 3 }} more
                    </span>
                  </div>
                  <span v-else class="text-muted">-</span>
                </span>

                <span v-else-if="props.column.field === 'return_Due'" class="text-nowrap">
                  {{ formatMoney(props.row.return_Due) }}
                </span>

                <span v-else-if="props.column.field === 'actions'" class="text-nowrap">
                  <a
                    title="Due & Sales Breakdown"
                    class="cursor-pointer mr-2"
                    v-b-tooltip.hover
                    @click="openCustomerBreakdown(props.row)"
                  >
                    <lucide-icon class="text-25 text-primary" name="file-text" />
                  </a>
                  <a
                    title="PDF"
                    class="cursor-pointer mr-2"
                    v-b-tooltip.hover
                    @click="Download_PDF(props.row, props.row.id)"
                  >
                    <lucide-icon class="text-25 text-success" name="copy" />
                  </a>
                  <router-link title="Full Customer Report" v-b-tooltip.hover :to="'/app/reports/detail_customer/' + props.row.id">
                    <lucide-icon class="text-25 text-info" name="eye" />
                  </router-link>
                </span>
              </template>
            </vue-good-table>
          </b-tab>

          <!-- Tab 2: Detailed Sale / Due / Product / Branch Breakdown -->
          <b-tab title="Due & Sales Breakdown (By Product & Branch)">
            <div class="d-flex justify-content-between align-items-center flex-wrap mb-2" style="gap: 0.5rem;">
              <div class="small text-muted">
                Showing <strong>{{ breakdownTotals.total_invoices }}</strong> invoice(s) ·
                Amount: <strong>{{ formatMoney(breakdownTotals.total_amount) }}</strong> ·
                Paid: <strong class="text-success">{{ formatMoney(breakdownTotals.total_paid) }}</strong> ·
                Due: <strong class="text-danger">{{ formatMoney(breakdownTotals.total_due) }}</strong>
              </div>
              <b-button @click="printBreakdownTable()" size="sm" variant="outline-secondary ripple">
                <lucide-icon name="printer" /> {{ $t("print") }}
              </b-button>
            </div>

            <vue-good-table
              mode="remote"
              :columns="breakdownColumns"
              :totalRows="breakdownTotalRows"
              :rows="breakdownRows"
              @on-page-change="onBreakdownPageChange"
              @on-per-page-change="onBreakdownPerPageChange"
              @on-search="onBreakdownSearch"
              :search-options="{
                placeholder: 'Search customer, invoice ref, product, branch...',
                enabled: true
              }"
              :pagination-options="{
                enabled: true,
                mode: 'records',
                nextLabel: 'next',
                prevLabel: 'prev'
              }"
              styleClass="tableOne table-hover vgt-table mt-2"
            >
              <template slot="table-row" slot-scope="props">
                <span v-if="props.column.field === 'client_name'">
                  <div class="font-weight-semibold">{{ props.row.client_name }}</div>
                  <small class="text-muted">{{ props.row.client_phone }}</small>
                </span>

                <span v-else-if="props.column.field === 'Ref'" class="text-nowrap">
                  <router-link :to="'/app/sales/detail/' + props.row.id" class="font-weight-semibold text-primary">
                    {{ props.row.Ref }}
                  </router-link>
                </span>

                <span v-else-if="props.column.field === 'warehouse_name'">
                  <span class="badge badge-outline-secondary">{{ props.row.warehouse_name }}</span>
                </span>

                <span v-else-if="props.column.field === 'sale_date'" class="text-nowrap">
                  {{ props.row.sale_date || '-' }}
                </span>

                <span v-else-if="props.column.field === 'credit_due_date'" class="text-nowrap">
                  <div v-if="props.row.credit_due_date">{{ props.row.credit_due_date }}</div>
                  <span v-else class="text-muted">-</span>
                  <div class="mt-1">
                    <span class="badge" :class="creditStatusBadgeClass(props.row.credit_status)">
                      {{ props.row.credit_status }}
                    </span>
                  </div>
                </span>

                <span v-else-if="props.column.field === 'products_summary'">
                  <div v-if="props.row.products && props.row.products.length" class="cr-products-list">
                    <span
                      v-for="(prod, idx) in props.row.products"
                      :key="props.row.id + '-' + prod.product_id + '-' + idx"
                      class="badge badge-light border mr-1 mb-1 text-left"
                    >
                      {{ prod.name }} <strong class="text-primary">×{{ prod.quantity }}</strong>
                    </span>
                  </div>
                  <span v-else class="text-muted">-</span>
                </span>

                <span v-else-if="props.column.field === 'GrandTotal'" class="text-nowrap">
                  {{ formatMoney(props.row.GrandTotal) }}
                </span>

                <span v-else-if="props.column.field === 'paid_amount'" class="text-nowrap text-success">
                  {{ formatMoney(props.row.paid_amount) }}
                </span>

                <span
                  v-else-if="props.column.field === 'due_amount'"
                  class="text-nowrap font-weight-bold"
                  :class="Number(props.row.due_amount) > 0 ? 'text-danger' : 'text-muted'"
                >
                  {{ formatMoney(props.row.due_amount) }}
                </span>
              </template>
            </vue-good-table>
          </b-tab>
        </b-tabs>
      </b-card>
    </div>

    <!-- Per-Customer Due & Sales Breakdown Modal -->
    <b-modal
      id="customer-breakdown-modal"
      v-model="showBreakdownModal"
      size="xl"
      hide-footer
      :title="selectedCustomer ? ('Due & Sales Breakdown — ' + selectedCustomer.name) : 'Due & Sales Breakdown'"
    >
      <div v-if="selectedCustomer">
        <div class="d-flex justify-content-between align-items-center flex-wrap mb-3" style="gap: 0.75rem;">
          <div class="small">
            <span class="mr-3"><strong>Phone:</strong> {{ selectedCustomer.phone || '-' }}</span>
            <span class="mr-3"><strong>Branch(es):</strong> {{ selectedCustomer.branches }}</span>
            <span class="mr-3"><strong>Total:</strong> {{ formatMoney(selectedCustomer.total_amount) }}</span>
            <span class="mr-3 text-success"><strong>Paid:</strong> {{ formatMoney(selectedCustomer.total_paid) }}</span>
            <span class="text-danger"><strong>Due Balance:</strong> {{ formatMoney(selectedCustomer.due) }}</span>
          </div>
          <div class="d-flex align-items-center" style="gap: 0.5rem;">
            <b-form-checkbox v-model="modalDueOnly" switch size="sm">
              Due invoices only
            </b-form-checkbox>
            <b-button size="sm" variant="outline-secondary" @click="printCustomerModal()">
              <lucide-icon name="printer" class="mr-1" /> {{ $t('print') }}
            </b-button>
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover table-sm table-bordered mb-0">
            <thead class="thead-light">
              <tr>
                <th>Invoice</th>
                <th>Branch</th>
                <th>Sale Date</th>
                <th>Due Date</th>
                <th>Status</th>
                <th>Products</th>
                <th class="text-right">Total</th>
                <th class="text-right">Paid</th>
                <th class="text-right">Due Balance</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="inv in filteredModalInvoices" :key="inv.id">
                <td class="text-nowrap">
                  <a :href="'/app/sales/detail/' + inv.id" target="_blank" rel="noopener noreferrer" class="font-weight-semibold">
                    {{ inv.Ref }}
                  </a>
                </td>
                <td class="text-nowrap">{{ inv.warehouse_name }}</td>
                <td class="text-nowrap">{{ inv.sale_date || '-' }}</td>
                <td class="text-nowrap">{{ inv.credit_due_date || '-' }}</td>
                <td class="text-nowrap">
                  <span class="badge" :class="creditStatusBadgeClass(inv.credit_status)">
                    {{ inv.credit_status }}
                  </span>
                </td>
                <td>
                  <div v-if="inv.products && inv.products.length" class="cr-products-list">
                    <span
                      v-for="(prod, idx) in inv.products"
                      :key="inv.id + '-m-' + prod.product_id + '-' + idx"
                      class="badge badge-light border mr-1 mb-1"
                    >
                      {{ prod.name }} <strong class="text-primary">×{{ prod.quantity }}</strong>
                    </span>
                  </div>
                  <span v-else class="text-muted">-</span>
                </td>
                <td class="text-right text-nowrap">{{ formatMoney(inv.GrandTotal) }}</td>
                <td class="text-right text-nowrap text-success">{{ formatMoney(inv.paid_amount) }}</td>
                <td class="text-right text-nowrap font-weight-bold" :class="inv.due_amount > 0 ? 'text-danger' : 'text-muted'">
                  {{ formatMoney(inv.due_amount) }}
                </td>
              </tr>
              <tr v-if="!filteredModalInvoices.length">
                <td colspan="9" class="text-center text-muted py-4">
                  No invoices found for this customer under the current filters.
                </td>
              </tr>
            </tbody>
            <tfoot v-if="filteredModalInvoices.length">
              <tr class="font-weight-bold bg-light">
                <td colspan="6">Total ({{ filteredModalInvoices.length }} invoice{{ filteredModalInvoices.length === 1 ? '' : 's' }})</td>
                <td class="text-right text-nowrap">{{ formatMoney(modalTotals.amount) }}</td>
                <td class="text-right text-nowrap text-success">{{ formatMoney(modalTotals.paid) }}</td>
                <td class="text-right text-nowrap text-danger">{{ formatMoney(modalTotals.due) }}</td>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>
    </b-modal>
  </div>
</template>

<script>
import NProgress from "nprogress";
import moment from "moment";
import { mapGetters } from "vuex";
import {
  formatPriceDisplay as formatPriceDisplayHelper,
  getPriceFormatSetting
} from "../../../../utils/priceFormat";

export default {
  metaInfo: {
    title: "Report Customers"
  },
  data() {
    return {
      isLoading: true,
      activeTab: 0,
      optionsLoaded: false,

      warehouses: [],
      customers: [],
      products: [],

      filters: {
        warehouse_id: null,
        client_id: null,
        product_id: null,
        due_status: "all",
        sale_from: "",
        sale_to: "",
        due_from: "",
        due_to: ""
      },

      dueStatusOptions: [
        { label: "All Customers", value: "all" },
        { label: "Has Due Balance", value: "has_due" },
        { label: "Overdue Only", value: "overdue" },
        { label: "Due Today", value: "due_today" },
        { label: "Within Due Date", value: "within_due" },
        { label: "Paid / No Due", value: "paid" }
      ],

      serverParams: {
        sort: { field: "due", type: "desc" },
        page: 1,
        perPage: 10
      },
      limit: "10",
      search: "",
      totalRows: 0,
      clients: [],
      summary: {
        total_customers: 0,
        total_sales_count: 0,
        total_amount: 0,
        total_paid: 0,
        total_due: 0,
        total_return_due: 0
      },
      rows: [
        {
          total_sales: "Total",
          children: []
        }
      ],

      breakdownParams: {
        page: 1,
        perPage: 10
      },
      breakdownLimit: "10",
      breakdownSearch: "",
      breakdownTotalRows: 0,
      breakdownRows: [],
      breakdownTotals: {
        total_invoices: 0,
        total_amount: 0,
        total_paid: 0,
        total_due: 0
      },

      showBreakdownModal: false,
      selectedCustomer: null,
      modalDueOnly: false
    };
  },

  computed: {
    ...mapGetters(["currentUser"]),

    customerOptions() {
      return this.customers.map(c => ({
        id: c.id,
        label: c.phone ? `${c.name} (${c.phone})` : c.name
      }));
    },

    productOptions() {
      return this.products.map(p => ({
        id: p.id,
        label: p.code ? `${p.name} (${p.code})` : p.name
      }));
    },

    columns() {
      return [
        { label: this.$t("CustomerName"), field: "name", tdClass: "text-left", thClass: "text-left" },
        { label: this.$t("Phone"), field: "phone", tdClass: "text-left", thClass: "text-left" },
        { label: "Branch", field: "branches", tdClass: "text-left", thClass: "text-left", sortable: false },
        { label: "Last Sale Date", field: "last_sale_date", tdClass: "text-left", thClass: "text-left" },
        { label: this.$t("TotalSales"), field: "total_sales", tdClass: "text-left", thClass: "text-left" },
        {
          label: this.$t("Amount"),
          field: "total_amount",
          type: "decimal",
          headerField: this.sumAmount,
          tdClass: "text-left",
          thClass: "text-left"
        },
        {
          label: this.$t("Paid"),
          field: "total_paid",
          type: "decimal",
          headerField: this.sumPaid,
          tdClass: "text-left",
          thClass: "text-left"
        },
        {
          label: this.$t("Total_Sale_Due"),
          field: "due",
          type: "decimal",
          headerField: this.sumDue,
          tdClass: "text-left",
          thClass: "text-left"
        },
        { label: "Due Date(s)", field: "due_dates", tdClass: "text-left", thClass: "text-left", sortable: false },
        {
          label: this.$t("Total_Sell_Return_Due"),
          field: "return_Due",
          type: "decimal",
          headerField: this.sumReturnDue,
          tdClass: "text-left",
          thClass: "text-left"
        },
        { label: this.$t("Action"), field: "actions", tdClass: "text-left", thClass: "text-left", sortable: false }
      ];
    },

    breakdownColumns() {
      return [
        { label: this.$t("CustomerName"), field: "client_name", tdClass: "text-left", thClass: "text-left", sortable: false },
        { label: "Invoice", field: "Ref", tdClass: "text-left", thClass: "text-left", sortable: false },
        { label: "Branch", field: "warehouse_name", tdClass: "text-left", thClass: "text-left", sortable: false },
        { label: "Sale Date", field: "sale_date", tdClass: "text-left", thClass: "text-left", sortable: false },
        { label: "Due Date", field: "credit_due_date", tdClass: "text-left", thClass: "text-left", sortable: false },
        { label: "Products", field: "products_summary", tdClass: "text-left", thClass: "text-left", sortable: false },
        { label: this.$t("Amount"), field: "GrandTotal", tdClass: "text-right", thClass: "text-right", sortable: false },
        { label: this.$t("Paid"), field: "paid_amount", tdClass: "text-right", thClass: "text-right", sortable: false },
        { label: "Due Balance", field: "due_amount", tdClass: "text-right", thClass: "text-right", sortable: false }
      ];
    },

    filteredModalInvoices() {
      if (!this.selectedCustomer || !Array.isArray(this.selectedCustomer.invoices)) {
        return [];
      }
      if (this.modalDueOnly) {
        return this.selectedCustomer.invoices.filter(inv => Number(inv.due_amount || 0) > 0.009);
      }
      return this.selectedCustomer.invoices;
    },

    modalTotals() {
      return this.filteredModalInvoices.reduce(
        (acc, inv) => {
          acc.amount += Number(inv.GrandTotal || 0);
          acc.paid += Number(inv.paid_amount || 0);
          acc.due += Number(inv.due_amount || 0);
          return acc;
        },
        { amount: 0, paid: 0, due: 0 }
      );
    }
  },

  methods: {
    formatMoney(amount) {
      const currency = this.currentUser && this.currentUser.currency ? this.currentUser.currency : "";
      const key = getPriceFormatSetting({ store: this.$store });
      const formatted = formatPriceDisplayHelper(Number(amount || 0), 2, key);
      return currency ? `${currency} ${formatted}` : formatted;
    },

    formatNumber(number, dec) {
      const value = (typeof number === "string" ? number : Number(number || 0).toString()).split(".");
      if (dec <= 0) return value[0];
      let formated = value[1] || "";
      if (formated.length > dec) return `${value[0]}.${formated.substr(0, dec)}`;
      while (formated.length < dec) formated += "0";
      return `${value[0]}.${formated}`;
    },

    dueDateBadgeClass(dateStr) {
      const today = moment().format("YYYY-MM-DD");
      if (dateStr < today) return "badge-outline-danger";
      if (dateStr === today) return "badge-outline-warning";
      return "badge-outline-info";
    },

    creditStatusBadgeClass(status) {
      if (status === "Overdue") return "badge-outline-danger";
      if (status === "Due Today") return "badge-outline-warning";
      if (status === "Within Due Date") return "badge-outline-info";
      if (status === "Paid") return "badge-outline-success";
      return "badge-outline-secondary";
    },

    sumField(rowObj, field) {
      if (!rowObj || !Array.isArray(rowObj.children)) return 0;
      return rowObj.children.reduce((sum, item) => sum + (Number(item[field]) || 0), 0);
    },

    sumAmount(rowObj) {
      return this.sumField(rowObj, "total_amount");
    },
    sumPaid(rowObj) {
      return this.sumField(rowObj, "total_paid");
    },
    sumDue(rowObj) {
      return this.sumField(rowObj, "due");
    },
    sumReturnDue(rowObj) {
      return this.sumField(rowObj, "return_Due");
    },

    buildFilterQueryParams(extra = {}) {
      const params = {
        ...extra
      };
      if (this.filters.warehouse_id) params.warehouse_id = this.filters.warehouse_id;
      if (this.filters.client_id) params.client_id = this.filters.client_id;
      if (this.filters.product_id) params.product_id = this.filters.product_id;
      if (this.filters.due_status && this.filters.due_status !== "all") params.due_status = this.filters.due_status;
      if (this.filters.sale_from) params.sale_from = this.filters.sale_from;
      if (this.filters.sale_to) params.sale_to = this.filters.sale_to;
      if (this.filters.due_from) params.due_from = this.filters.due_from;
      if (this.filters.due_to) params.due_to = this.filters.due_to;
      return params;
    },

    applyFilters() {
      this.serverParams.page = 1;
      this.breakdownParams.page = 1;
      this.Get_Client_Report(1);
      if (this.activeTab === 1) {
        this.Get_Due_Breakdown(1);
      }
    },

    resetFilters() {
      this.filters = {
        warehouse_id: null,
        client_id: null,
        product_id: null,
        due_status: "all",
        sale_from: "",
        sale_to: "",
        due_from: "",
        due_to: ""
      };
      this.search = "";
      this.breakdownSearch = "";
      this.applyFilters();
    },

    onTabChange(tabIndex) {
      if (tabIndex === 1) {
        this.Get_Due_Breakdown(this.breakdownParams.page);
      }
    },

    openCustomerBreakdown(customer) {
      this.selectedCustomer = customer;
      this.modalDueOnly = ["has_due", "overdue", "due_today", "within_due"].includes(this.filters.due_status);
      this.showBreakdownModal = true;
    },

    Download_PDF(client, id) {
      NProgress.start();
      NProgress.set(0.1);
      axios
        .get("report/client_pdf/" + id, {
          responseType: "blob",
          headers: { "Content-Type": "application/json" }
        })
        .then(response => {
          const url = window.URL.createObjectURL(new Blob([response.data]));
          const link = document.createElement("a");
          link.href = url;
          link.setAttribute("download", "report-" + client.name + ".pdf");
          document.body.appendChild(link);
          link.click();
          setTimeout(() => NProgress.done(), 500);
        })
        .catch(() => {
          setTimeout(() => NProgress.done(), 500);
        });
    },

    updateParams(newProps) {
      this.serverParams = Object.assign({}, this.serverParams, newProps);
    },

    onPageChange({ currentPage }) {
      if (this.serverParams.page !== currentPage) {
        this.updateParams({ page: currentPage });
        this.Get_Client_Report(currentPage);
      }
    },

    onPerPageChange({ currentPerPage }) {
      if (this.limit !== currentPerPage) {
        this.limit = currentPerPage;
        this.updateParams({ page: 1, perPage: currentPerPage });
        this.Get_Client_Report(1);
      }
    },

    onSortChange(params) {
      this.updateParams({
        sort: { type: params[0].type, field: params[0].field }
      });
      this.Get_Client_Report(this.serverParams.page);
    },

    onSearch(value) {
      this.search = value.searchTerm;
      this.updateParams({ page: 1 });
      this.Get_Client_Report(1);
    },

    onBreakdownPageChange({ currentPage }) {
      if (this.breakdownParams.page !== currentPage) {
        this.breakdownParams.page = currentPage;
        this.Get_Due_Breakdown(currentPage);
      }
    },

    onBreakdownPerPageChange({ currentPerPage }) {
      if (this.breakdownLimit !== currentPerPage) {
        this.breakdownLimit = currentPerPage;
        this.breakdownParams.page = 1;
        this.breakdownParams.perPage = currentPerPage;
        this.Get_Due_Breakdown(1);
      }
    },

    onBreakdownSearch(value) {
      this.breakdownSearch = value.searchTerm;
      this.breakdownParams.page = 1;
      this.Get_Due_Breakdown(1);
    },

    escapeHtml(str) {
      return String(str == null ? "" : str)
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;");
    },

    activeFilterSummary() {
      const parts = [];
      if (this.filters.warehouse_id) {
        const w = this.warehouses.find(item => item.id === this.filters.warehouse_id);
        if (w) parts.push(`Branch: ${w.name}`);
      }
      if (this.filters.client_id) {
        const c = this.customers.find(item => item.id === this.filters.client_id);
        if (c) parts.push(`Customer: ${c.name}`);
      }
      if (this.filters.due_status && this.filters.due_status !== "all") {
        const d = this.dueStatusOptions.find(item => item.value === this.filters.due_status);
        if (d) parts.push(`Due: ${d.label}`);
      }
      if (this.filters.product_id) {
        const p = this.products.find(item => item.id === this.filters.product_id);
        if (p) parts.push(`Product: ${p.name}`);
      }
      if (this.filters.sale_from || this.filters.sale_to) {
        parts.push(`Sale Date: ${this.filters.sale_from || "..."} to ${this.filters.sale_to || "..."}`);
      }
      if (this.filters.due_from || this.filters.due_to) {
        parts.push(`Due Date: ${this.filters.due_from || "..."} to ${this.filters.due_to || "..."}`);
      }
      return parts.length ? parts.join(" | ") : "All Branches & Customers";
    },

    openPrintWindow(title, subtitle, tableHTML) {
      const w = window.open("", "_blank");
      if (!w) {
        alert("Please allow popups to print");
        return;
      }
      const doc = w.document;
      doc.open();
      doc.write(`<!doctype html>
<html>
  <head>
    <meta charset="utf-8" />
    <title>${this.escapeHtml(title)}</title>
    <style>
      @media print { @page { size: A4 landscape; margin: 0.4cm; } }
      body { margin: 0.4cm; font-family: Arial, sans-serif; color: #1f2937; }
      .print-header { font-weight: 700; font-size: 15px; margin-bottom: 4px; }
      .print-sub { font-size: 11px; color: #6b7280; margin-bottom: 10px; }
      table { width: 100%; border-collapse: collapse; font-size: 10px; }
      th, td { border: 1px solid #d1d5db; padding: 6px 8px; text-align: left; vertical-align: top; }
      th { background: #f3f4f6; font-weight: 700; }
      .text-right { text-align: right; }
      tfoot td { background: #f9fafb; font-weight: 700; }
    </style>
  </head>
  <body>
    <div class="print-header">${this.escapeHtml(title)}</div>
    <div class="print-sub">${this.escapeHtml(subtitle)}</div>
    ${tableHTML}
  </body>
</html>`);
      doc.close();
      w.focus();
      setTimeout(() => {
        w.print();
        w.close();
      }, 350);
    },

    printSummaryTable() {
      const clients = Array.isArray(this.rows[0] && this.rows[0].children) ? this.rows[0].children : [];
      let html = "<table><thead><tr><th>Customer</th><th>Phone</th><th>Branch</th><th>Last Sale</th><th>Sales</th><th class='text-right'>Amount</th><th class='text-right'>Paid</th><th class='text-right'>Due Balance</th><th>Due Date(s)</th><th class='text-right'>Return Due</th></tr></thead><tbody>";
      clients.forEach(c => {
        html += `<tr>
          <td>${this.escapeHtml(c.name)}</td>
          <td>${this.escapeHtml(c.phone || "-")}</td>
          <td>${this.escapeHtml(c.branches || "-")}</td>
          <td>${this.escapeHtml(c.last_sale_date || "-")}</td>
          <td>${c.total_sales || 0}</td>
          <td class='text-right'>${this.escapeHtml(this.formatMoney(c.total_amount))}</td>
          <td class='text-right'>${this.escapeHtml(this.formatMoney(c.total_paid))}</td>
          <td class='text-right'>${this.escapeHtml(this.formatMoney(c.due))}</td>
          <td>${this.escapeHtml((c.due_dates || []).join(", ") || "-")}</td>
          <td class='text-right'>${this.escapeHtml(this.formatMoney(c.return_Due))}</td>
        </tr>`;
      });
      html += `</tbody><tfoot><tr>
        <td colspan='5'>Total (${this.summary.total_customers} customers)</td>
        <td class='text-right'>${this.escapeHtml(this.formatMoney(this.summary.total_amount))}</td>
        <td class='text-right'>${this.escapeHtml(this.formatMoney(this.summary.total_paid))}</td>
        <td class='text-right'>${this.escapeHtml(this.formatMoney(this.summary.total_due))}</td>
        <td></td>
        <td class='text-right'>${this.escapeHtml(this.formatMoney(this.summary.total_return_due))}</td>
      </tr></tfoot></table>`;
      this.openPrintWindow(`${this.$t("Reports")} / ${this.$t("CustomersReport")}`, this.activeFilterSummary(), html);
    },

    printBreakdownTable() {
      let html = "<table><thead><tr><th>Customer</th><th>Invoice</th><th>Branch</th><th>Sale Date</th><th>Due Date</th><th>Status</th><th>Products</th><th class='text-right'>Amount</th><th class='text-right'>Paid</th><th class='text-right'>Due Balance</th></tr></thead><tbody>";
      this.breakdownRows.forEach(inv => {
        html += `<tr>
          <td>${this.escapeHtml(inv.client_name)} (${this.escapeHtml(inv.client_phone)})</td>
          <td>${this.escapeHtml(inv.Ref)}</td>
          <td>${this.escapeHtml(inv.warehouse_name)}</td>
          <td>${this.escapeHtml(inv.sale_date || "-")}</td>
          <td>${this.escapeHtml(inv.credit_due_date || "-")}</td>
          <td>${this.escapeHtml(inv.credit_status)}</td>
          <td>${this.escapeHtml(inv.products_summary || "-")}</td>
          <td class='text-right'>${this.escapeHtml(this.formatMoney(inv.GrandTotal))}</td>
          <td class='text-right'>${this.escapeHtml(this.formatMoney(inv.paid_amount))}</td>
          <td class='text-right'>${this.escapeHtml(this.formatMoney(inv.due_amount))}</td>
        </tr>`;
      });
      html += `</tbody><tfoot><tr>
        <td colspan='7'>Total (${this.breakdownTotals.total_invoices} invoices)</td>
        <td class='text-right'>${this.escapeHtml(this.formatMoney(this.breakdownTotals.total_amount))}</td>
        <td class='text-right'>${this.escapeHtml(this.formatMoney(this.breakdownTotals.total_paid))}</td>
        <td class='text-right'>${this.escapeHtml(this.formatMoney(this.breakdownTotals.total_due))}</td>
      </tr></tfoot></table>`;
      this.openPrintWindow("Customers Due & Sales Breakdown", this.activeFilterSummary(), html);
    },

    printCustomerModal() {
      if (!this.selectedCustomer) return;
      let html = "<table><thead><tr><th>Invoice</th><th>Branch</th><th>Sale Date</th><th>Due Date</th><th>Status</th><th>Products</th><th class='text-right'>Total</th><th class='text-right'>Paid</th><th class='text-right'>Due Balance</th></tr></thead><tbody>";
      this.filteredModalInvoices.forEach(inv => {
        html += `<tr>
          <td>${this.escapeHtml(inv.Ref)}</td>
          <td>${this.escapeHtml(inv.warehouse_name)}</td>
          <td>${this.escapeHtml(inv.sale_date || "-")}</td>
          <td>${this.escapeHtml(inv.credit_due_date || "-")}</td>
          <td>${this.escapeHtml(inv.credit_status)}</td>
          <td>${this.escapeHtml(inv.products_summary || "-")}</td>
          <td class='text-right'>${this.escapeHtml(this.formatMoney(inv.GrandTotal))}</td>
          <td class='text-right'>${this.escapeHtml(this.formatMoney(inv.paid_amount))}</td>
          <td class='text-right'>${this.escapeHtml(this.formatMoney(inv.due_amount))}</td>
        </tr>`;
      });
      html += `</tbody><tfoot><tr>
        <td colspan='6'>Total (${this.filteredModalInvoices.length} invoices)</td>
        <td class='text-right'>${this.escapeHtml(this.formatMoney(this.modalTotals.amount))}</td>
        <td class='text-right'>${this.escapeHtml(this.formatMoney(this.modalTotals.paid))}</td>
        <td class='text-right'>${this.escapeHtml(this.formatMoney(this.modalTotals.due))}</td>
      </tr></tfoot></table>`;
      this.openPrintWindow(
        `Customer Breakdown — ${this.selectedCustomer.name}`,
        `Phone: ${this.selectedCustomer.phone || "-"} | ${this.activeFilterSummary()}`,
        html
      );
    },

    Get_Client_Report(page) {
      NProgress.start();
      NProgress.set(0.1);
      const params = this.buildFilterQueryParams({
        page,
        SortField: this.serverParams.sort.field,
        SortType: this.serverParams.sort.type,
        search: this.search,
        limit: this.limit,
        include_options: this.optionsLoaded ? 0 : 1
      });
      axios
        .get("report/client", { params })
        .then(response => {
          this.clients = response.data.report || [];
          this.totalRows = response.data.totalRows || 0;
          this.rows[0].children = this.clients;
          if (response.data.summary) {
            this.summary = response.data.summary;
          }
          if (!this.optionsLoaded) {
            if (Array.isArray(response.data.warehouses)) this.warehouses = response.data.warehouses;
            if (Array.isArray(response.data.customers)) this.customers = response.data.customers;
            if (Array.isArray(response.data.products)) this.products = response.data.products;
            this.optionsLoaded = true;
          }
          NProgress.done();
          this.isLoading = false;
        })
        .catch(() => {
          NProgress.done();
          setTimeout(() => {
            this.isLoading = false;
          }, 500);
        });
    },

    Get_Due_Breakdown(page) {
      NProgress.start();
      NProgress.set(0.1);
      const params = this.buildFilterQueryParams({
        page,
        search: this.breakdownSearch,
        limit: this.breakdownLimit
      });
      axios
        .get("report/client_due_breakdown", { params })
        .then(response => {
          this.breakdownRows = response.data.invoices || [];
          this.breakdownTotalRows = response.data.totalRows || 0;
          if (response.data.totals) {
            this.breakdownTotals = response.data.totals;
          }
          NProgress.done();
        })
        .catch(() => {
          NProgress.done();
        });
    }
  },

  created() {
    this.Get_Client_Report(1);
  }
};
</script>

<style scoped>
.cr-kpi-card {
  background: #ffffff;
  border-radius: 10px;
  padding: 0.9rem 1.1rem;
  box-shadow: 0 2px 6px rgba(15, 23, 42, 0.05);
  border: 1px solid #eef2f7;
  height: 100%;
}

.cr-kpi-label {
  display: block;
  font-size: 0.78rem;
  color: #64748b;
  margin-bottom: 0.25rem;
}

.cr-kpi-value {
  font-size: 1.2rem;
  font-weight: 700;
}

.cr-products-list {
  display: flex;
  flex-wrap: wrap;
  max-width: 340px;
}

.cr-products-list .badge {
  white-space: normal;
  font-weight: 500;
  line-height: 1.3;
}
</style>
