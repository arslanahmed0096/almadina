<template>
  <div class="main-content">
    <breadcumb :page="title" folder="Procurement" />
    <b-card>
      <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
        <div class="mb-2 mr-2" style="width: 100%; max-width: 400px;">
          <b-input-group>
            <b-input-group-prepend is-text style="background: #f8f9fc; border-color: #ced4da;">
              <span v-if="isLoading" class="spinner-border spinner-border-sm text-primary" aria-hidden="true"></span>
              <lucide-icon v-else name="search" />
            </b-input-group-prepend>
            <b-form-input
              v-model="search"
              @input="onSearchInput"
              @keyup.enter="load(1)"
              placeholder="Search references, supplier, product, vehicle or bilty"
            />
            <b-input-group-append v-if="search">
              <b-button variant="outline-secondary" @click="clearSearch" title="Clear search">
                <lucide-icon name="x" />
              </b-button>
            </b-input-group-append>
          </b-input-group>
        </div>
        <div class="d-flex flex-wrap align-items-center mb-2">
          <b-button
            size="sm"
            variant="outline-info ripple"
            class="mr-2"
            v-b-toggle.procurement-filter-sidebar
          >
            <lucide-icon name="filter" />
            {{ $t('Filter') || 'Filter' }}
            <span v-if="activeFilterCount > 0" class="badge badge-info ml-1">{{ activeFilterCount }}</span>
          </b-button>
          <b-button
            v-if="activeFilterCount > 0"
            size="sm"
            variant="outline-danger ripple"
            class="mr-2"
            @click="resetFilters"
          >
            <lucide-icon name="x" />
            {{ $t('Reset') || 'Reset' }}
          </b-button>
          <router-link v-if="kind === 'orders' && can('purchase_orders_create')" class="btn btn-primary btn-sm" to="/app/procurement/purchase-orders/create"><lucide-icon name="plus" /> New Purchase Order</router-link>
          <router-link v-if="kind === 'gates' && can('gate_passes_create')" class="btn btn-primary btn-sm" to="/app/procurement/gate-passes/create"><lucide-icon name="plus" /> Add Gate Pass</router-link>
        </div>
      </div>
      <div class="table-responsive">
        <table class="table table-hover">
          <thead><tr><th v-for="column in columns" :key="column.key">{{ column.label }}</th><th>Actions</th></tr></thead>
          <tbody>
            <tr v-for="row in rows" :key="row.id">
              <td v-for="column in columns" :key="column.key">
                <span
                  v-if="isStatusColumn(column.key)"
                  :class="['badge', 'badge-light-' + badgeVariant(value(row, column.key))]"
                >{{ label(value(row, column.key)) }}</span>
                <router-link
                  v-else-if="(kind === 'gates' && (column.key === 'number' || column.key === 'purchase_order.number')) || (kind === 'orders' && column.key === 'number')"
                  :to="detailUrl(row)"
                  class="font-weight-bold text-primary"
                >{{ value(row, column.key) }}</router-link>
                <span v-else>{{ value(row, column.key) }}</span>
              </td>
              <td class="action-icons">
                <router-link class="btn btn-sm btn-outline-primary action-icon" :to="detailUrl(row)" title="View" aria-label="View"><lucide-icon name="eye" /></router-link>
                <b-button
                  v-if="kind === 'orders' || kind === 'gates'"
                  size="sm"
                  variant="outline-info"
                  class="action-icon ml-1"
                  :disabled="downloadingPdfId === row.id"
                  title="Download PDF"
                  aria-label="Download PDF"
                  @click="downloadPdf(row)"
                >
                  <span v-if="downloadingPdfId === row.id" class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                  <lucide-icon v-else name="file-text" />
                </b-button>
                <router-link
                  v-if="kind === 'gates' && row.can_edit"
                  class="btn btn-sm btn-outline-success action-icon ml-1"
                  :to="'/app/procurement/gate-passes/' + row.id + '/edit'"
                  title="Edit"
                  aria-label="Edit"
                ><lucide-icon name="pencil" /></router-link>
                <router-link
                  v-if="kind === 'orders' && row.can_edit"
                  class="btn btn-sm btn-outline-success action-icon ml-1"
                  :to="'/app/procurement/purchase-orders/' + row.id + '/edit'"
                  title="Edit"
                  aria-label="Edit"
                ><lucide-icon name="pencil" /></router-link>
                <router-link
                  v-if="kind === 'gates' && can('Purchases_add') && row.can_invoice && ['accepted', 'partially_accepted'].includes(row.status)"
                  class="btn btn-sm btn-outline-success action-icon ml-1"
                  :to="{ path: '/app/purchases/store', query: { gate_pass: row.number } }"
                  title="Invoice"
                  aria-label="Invoice"
                ><lucide-icon name="file-plus" /></router-link>
                <b-button
                  v-if="kind === 'gates' && row.can_delete"
                  size="sm"
                  variant="outline-danger"
                  class="action-icon ml-1"
                  :disabled="deletingGatePassId === row.id"
                  title="Delete"
                  aria-label="Delete"
                  @click="deleteGatePass(row)"
                >
                  <span v-if="deletingGatePassId === row.id" class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                  <lucide-icon v-else name="trash-2" />
                </b-button>
                <b-button
                  v-if="kind === 'orders' && row.can_delete"
                  size="sm"
                  variant="outline-danger"
                  class="action-icon ml-1"
                  :disabled="deletingPurchaseOrderId === row.id"
                  title="Delete"
                  aria-label="Delete"
                  @click="deletePurchaseOrder(row)"
                >
                  <span v-if="deletingPurchaseOrderId === row.id" class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                  <lucide-icon v-else name="trash-2" />
                </b-button>
              </td>
            </tr>
            <tr v-if="!rows.length"><td :colspan="columns.length + 1" class="text-center text-muted py-5">No records found</td></tr>
          </tbody>
        </table>
      </div>
      <div class="d-flex flex-wrap justify-content-center align-items-center mt-3" style="gap: 16px;">
        <div class="d-flex align-items-center">
          <span class="small text-muted mr-2">Show</span>
          <b-form-select
            v-model.number="limit"
            size="sm"
            style="width: 78px;"
            :options="[10, 20, 50, 100]"
            @change="load(1)"
          />
        </div>
        <b-pagination v-model="page" :total-rows="total" :per-page="limit" align="center" class="mb-0" @change="load" />
      </div>
    </b-card>

    <!-- Sidebar Filter (matches All Sales filter drawer) -->
    <b-sidebar id="procurement-filter-sidebar" :title="$t('Filter') || 'Filter'" bg-variant="white" right shadow>
      <div class="px-3 py-2">
        <b-row>
          <!-- Date From -->
          <b-col md="12">
            <b-form-group label="Date From">
              <b-form-input type="date" v-model="filters.date_from" />
            </b-form-group>
          </b-col>

          <!-- Date To -->
          <b-col md="12">
            <b-form-group label="Date To">
              <b-form-input type="date" v-model="filters.date_to" />
            </b-form-group>
          </b-col>

          <!-- Reference -->
          <b-col md="12">
            <b-form-group :label="referenceFilterLabel">
              <b-form-input v-model="filters.reference" :placeholder="referenceFilterLabel" @keyup.enter="applyFilters" />
            </b-form-group>
          </b-col>

          <!-- Supplier -->
          <b-col md="12">
            <b-form-group :label="$t('Supplier') || 'Supplier'">
              <v-select
                v-model="filters.provider_id"
                :reduce="opt => opt.value"
                placeholder="Choose Supplier"
                :options="providers.map(p => ({ label: p.name, value: p.id }))"
              />
            </b-form-group>
          </b-col>

          <!-- Warehouse / Destination -->
          <b-col md="12">
            <b-form-group label="Destination / Warehouse">
              <v-select
                v-model="filters.warehouse_id"
                :reduce="opt => opt.value"
                placeholder="Choose Warehouse"
                :options="warehouses.map(w => ({ label: w.name, value: w.id }))"
              />
            </b-form-group>
          </b-col>

          <!-- Status -->
          <b-col md="12">
            <b-form-group :label="statusFilterLabel">
              <v-select
                v-model="filters.status"
                :reduce="opt => opt.value"
                placeholder="Choose Status"
                :options="statusOptions"
              />
            </b-form-group>
          </b-col>

          <!-- Gate Pass Status (Purchase Orders only) -->
          <b-col md="12" v-if="kind === 'orders'">
            <b-form-group label="Gate Pass Status">
              <v-select
                v-model="filters.gate_pass_status"
                :reduce="opt => opt.value"
                placeholder="Choose Gate Pass Status"
                :options="gatePassStatusOptions"
              />
            </b-form-group>
          </b-col>

          <!-- Gate Pass-specific filters -->
          <b-col md="12" v-if="kind === 'gates'">
            <b-form-group label="Invoice Status">
              <v-select
                v-model="filters.invoice_status"
                :reduce="opt => opt.value"
                placeholder="Choose Invoice Status"
                :options="invoiceStatusOptions"
              />
            </b-form-group>
          </b-col>

          <b-col md="12" v-if="kind === 'gates'">
            <b-form-group label="Receipt Type">
              <v-select
                v-model="filters.receipt_type"
                :reduce="opt => opt.value"
                placeholder="All Receipt Types"
                :options="[
                  { label: 'Against Purchase Order', value: 'purchase_order' },
                  { label: 'Direct Receipt', value: 'direct' }
                ]"
              />
            </b-form-group>
          </b-col>

          <b-col md="12" v-if="kind === 'gates'">
            <b-form-group label="Vehicle Number">
              <b-form-input v-model="filters.vehicle_number" placeholder="Vehicle number" @keyup.enter="applyFilters" />
            </b-form-group>
          </b-col>

          <b-col md="12" v-if="kind === 'gates'">
            <b-form-group label="Bilty Number">
              <b-form-input v-model="filters.bilty_number" placeholder="Bilty number" @keyup.enter="applyFilters" />
            </b-form-group>
          </b-col>

          <!-- Tax Type (Supplier Invoices only) -->
          <b-col md="12" v-if="kind === 'invoices'">
            <b-form-group label="Tax Type">
              <v-select
                v-model="filters.tax_type"
                :reduce="opt => opt.value"
                placeholder="Choose Tax Type"
                :options="[
                  { label: 'GST', value: 'gst' },
                  { label: 'Non-GST', value: 'non_gst' }
                ]"
              />
            </b-form-group>
          </b-col>

          <b-col md="6" sm="12">
            <b-button @click="applyFilters" variant="primary btn-block ripple m-1" size="sm">
              <lucide-icon name="filter" />
              {{ $t('Filter') || 'Filter' }}
            </b-button>
          </b-col>
          <b-col md="6" sm="12">
            <b-button @click="resetFilters" variant="danger ripple btn-block m-1" size="sm">
              <lucide-icon name="power" />
              {{ $t('Reset') || 'Reset' }}
            </b-button>
          </b-col>
        </b-row>
      </div>
    </b-sidebar>
  </div>
</template>

<script>
import { mapGetters } from 'vuex';

export default {
  data: () => ({
    rows: [],
    total: 0,
    page: 1,
    limit: 20,
    search: '',
    isLoading: false,
    searchTimer: null,
    activeController: null,
    providers: [],
    warehouses: [],
    filtersLoaded: false,
    filters: {
      date_from: '',
      date_to: '',
      reference: '',
      provider_id: null,
      warehouse_id: null,
      status: null,
      gate_pass_status: null,
      invoice_status: null,
      receipt_type: null,
      vehicle_number: '',
      bilty_number: '',
      tax_type: null
    },
    deletingGatePassId: null,
    deletingPurchaseOrderId: null,
    downloadingPdfId: null
  }),
  computed: {
    ...mapGetters(['currentUserPermissions']),
    kind() { return this.$route.meta.kind; },
    title() { return { orders: 'Purchase Orders', gates: 'Gate Passes', invoices: 'Supplier Invoices' }[this.kind]; },
    referenceFilterLabel() {
      return { orders: 'PO Number', gates: 'Gate Pass / PO Number', invoices: 'Invoice / PO Number' }[this.kind] || 'Reference';
    },
    statusFilterLabel() {
      return { orders: 'PO Status', gates: 'Gate Pass Status', invoices: 'Invoice Status' }[this.kind] || 'Status';
    },
    statusOptions() {
      if (this.kind === 'orders') {
        return [
          { label: 'Draft', value: 'draft' },
          { label: 'Issued', value: 'issued' },
          { label: 'Partially Received', value: 'partially_received' },
          { label: 'Fully Received', value: 'fully_received' },
          { label: 'Partially Invoiced', value: 'partially_invoiced' },
          { label: 'Fully Invoiced', value: 'fully_invoiced' },
          { label: 'Partially Purchased', value: 'partially_purchased' },
          { label: 'Completed', value: 'completed' },
          { label: 'Cancelled', value: 'cancelled' }
        ];
      }
      if (this.kind === 'gates') {
        return [
          { label: 'Pending', value: 'pending' },
          { label: 'Accepted', value: 'accepted' },
          { label: 'Partially Accepted', value: 'partially_accepted' },
          { label: 'Rejected', value: 'rejected' },
          { label: 'Cancelled', value: 'cancelled' }
        ];
      }
      return [
        { label: 'Draft', value: 'draft' },
        { label: 'Posted', value: 'posted' },
        { label: 'Cancelled', value: 'cancelled' }
      ];
    },
    gatePassStatusOptions() {
      return [
        { label: 'Pending Gate Pass', value: 'pending_gate_pass' },
        { label: 'Partial Gate Pass', value: 'partial_gate_pass' },
        { label: 'Gate Pass Received', value: 'gate_pass_received' },
        { label: 'Cancelled', value: 'cancelled' }
      ];
    },
    invoiceStatusOptions() {
      return [
        { label: 'Pending Invoice', value: 'pending_invoice' },
        { label: 'Partial Invoice Received', value: 'partial_invoice_received' },
        { label: 'Completed Invoice', value: 'completed_invoice' },
        { label: 'Not Applicable', value: 'not_applicable' }
      ];
    },
    activeFilterCount() {
      return Object.values(this.filters).filter(v => v !== null && v !== undefined && String(v).trim() !== '').length;
    },
    columns() {
      return {
        orders: [
          { key: 'number', label: 'PO Number' }, { key: 'order_date', label: 'Date' }, { key: 'provider.name', label: 'Supplier' },
          { key: 'warehouse.name', label: 'Destination' }, { key: 'progress.ordered', label: 'Ordered' }, { key: 'progress.received', label: 'Received' },
          { key: 'gate_pass_status', label: 'Gate Pass Status' }, { key: 'progress.remaining', label: 'Remaining' },
          { key: 'progress.invoiced', label: 'Invoiced' }, { key: 'status', label: 'PO Status' }
        ],
        gates: [
          { key: 'number', label: 'Gate Pass' }, { key: 'supplier_gate_pass_number', label: 'Supplier GP' }, { key: 'purchase_order.number', label: 'PO Number' },
          { key: 'provider.name', label: 'Supplier' }, { key: 'delivered_at', label: 'Delivery' }, { key: 'vehicle_number', label: 'Vehicle' },
          { key: 'bilty_number', label: 'Bilty' }, { key: 'accepted_quantity', label: 'Accepted' },
          { key: 'po_remaining_quantity', label: 'PO Remaining' }, { key: 'invoice_status', label: 'Invoice Status' },
          { key: 'status', label: 'Gate Pass Status' }
        ],
        invoices: [
          { key: 'supplier_invoice_number', label: 'Supplier Invoice' }, { key: 'provider.name', label: 'Supplier' }, { key: 'purchase_order.number', label: 'PO Number' },
          { key: 'gate_pass.number', label: 'Gate Pass' }, { key: 'invoice_date', label: 'Invoice Date' }, { key: 'tax_type', label: 'Tax Type' },
          { key: 'grand_total', label: 'Amount' }, { key: 'status', label: 'Status' }, { key: 'purchase.payment_statut', label: 'Payment' }
        ]
      }[this.kind];
    }
  },
  watch: {
    kind() {
      this.search = '';
      this.filters = {
        date_from: '',
        date_to: '',
        reference: '',
        provider_id: null,
        warehouse_id: null,
        status: null,
        gate_pass_status: null,
        invoice_status: null,
        receipt_type: null,
        vehicle_number: '',
        bilty_number: '',
        tax_type: null
      };
      this.load(1);
    }
  },
  mounted() { this.load(1); },
  beforeDestroy() {
    if (this.searchTimer) clearTimeout(this.searchTimer);
    if (this.activeController) this.activeController.abort();
  },
  methods: {
    can(permission) { return (this.currentUserPermissions || []).includes(permission); },
    endpoint() { return { orders: 'purchase-orders', gates: 'gate-passes', invoices: 'supplier-invoices' }[this.kind]; },
    onSearchInput() {
      if (this.searchTimer) clearTimeout(this.searchTimer);
      this.searchTimer = setTimeout(() => {
        this.load(1);
      }, 300);
    },
    clearSearch() {
      this.search = '';
      if (this.searchTimer) clearTimeout(this.searchTimer);
      this.load(1);
    },
    applyFilters() {
      this.load(1);
    },
    resetFilters() {
      this.filters = {
        date_from: '',
        date_to: '',
        reference: '',
        provider_id: null,
        warehouse_id: null,
        status: null,
        gate_pass_status: null,
        invoice_status: null,
        receipt_type: null,
        vehicle_number: '',
        bilty_number: '',
        tax_type: null
      };
      this.load(1);
    },
    load(page = 1) {
      this.page = page;
      if (this.activeController) {
        this.activeController.abort();
      }
      this.activeController = typeof AbortController !== 'undefined' ? new AbortController() : null;
      this.isLoading = true;

      const params = {
        page,
        limit: this.limit,
        search: (this.search || '').trim()
      };
      if (!this.filtersLoaded) {
        params.with_filters = 1;
      }
      if (this.filters.date_from) params.date_from = this.filters.date_from;
      if (this.filters.date_to) params.date_to = this.filters.date_to;
      if (this.filters.reference && this.filters.reference.trim()) params.reference = this.filters.reference.trim();
      if (this.filters.provider_id) params.provider_id = this.filters.provider_id;
      if (this.filters.warehouse_id) params.warehouse_id = this.filters.warehouse_id;
      if (this.filters.status) params.status = this.filters.status;
      if (this.kind === 'orders' && this.filters.gate_pass_status) params.gate_pass_status = this.filters.gate_pass_status;
      if (this.kind === 'gates' && this.filters.invoice_status) params.invoice_status = this.filters.invoice_status;
      if (this.kind === 'gates' && this.filters.receipt_type) params.receipt_type = this.filters.receipt_type;
      if (this.kind === 'gates' && this.filters.vehicle_number && this.filters.vehicle_number.trim()) params.vehicle_number = this.filters.vehicle_number.trim();
      if (this.kind === 'gates' && this.filters.bilty_number && this.filters.bilty_number.trim()) params.bilty_number = this.filters.bilty_number.trim();
      if (this.kind === 'invoices' && this.filters.tax_type) params.tax_type = this.filters.tax_type;

      const config = { params };
      if (this.activeController) {
        config.signal = this.activeController.signal;
      }

      axios
        .get('procurement/' + this.endpoint(), config)
        .then(response => {
          this.rows = response.data.data || [];
          this.total = response.data.total || 0;
          if (response.data.filter_options) {
            this.providers = response.data.filter_options.providers || [];
            this.warehouses = response.data.filter_options.warehouses || [];
            this.filtersLoaded = true;
          }
          this.isLoading = false;
        })
        .catch(error => {
          if (error && (error.code === 'ERR_CANCELED' || error.name === 'CanceledError' || error.name === 'AbortError')) {
            return;
          }
          this.isLoading = false;
        });
    },
    value(row, key) {
      const result = key.split('.').reduce((value, part) => value && value[part], row);
      if (key === 'purchase_order.number' && !result) return 'Direct receipt';
      if (['accepted_quantity', 'po_remaining_quantity', 'progress.ordered', 'progress.received', 'progress.remaining', 'progress.invoiced'].includes(key) && result !== null && result !== undefined) {
        return Number(result).toLocaleString(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 6 });
      }
      if (['order_date', 'delivered_at', 'invoice_date'].includes(key) && result) {
        const [year, month, day] = String(result).split('T')[0].split('-');
        if (year && month && day) return `${day}-${month}-${year}`;
      }
      return result ?? '-';
    },
    label(value) { return String(value || '').replaceAll('_', ' ').replace(/\b\w/g, char => char.toUpperCase()); },
    isStatusColumn(key) { return ['status', 'gate_pass_status', 'invoice_status'].includes(key); },
    badgeVariant(value) {
      const status = String(value || '').toLowerCase();
      if (status.includes('cancelled') || status === 'rejected' || status === 'not applicable') return 'secondary';
      if (status.includes('partial')) return 'info';
      if (status.includes('pending') || status === 'draft' || status === 'issued') return 'warning';
      if (status.includes('received') || status.includes('completed') || status === 'accepted' || status === 'posted') return 'success';
      return 'primary';
    },
    errorMessage(error, fallback) {
      // The global Axios interceptor unwraps most 4xx responses before rejecting,
      // while network/5xx errors can still arrive as a normal Axios error.
      const data = error?.response?.data || error;
      if (typeof data === 'string') return data;
      const validationMessage = Object.values(data?.errors || {}).flat()[0];
      return validationMessage || data?.message || error?.message || fallback;
    },
    async deleteGatePass(row) {
      const confirmed = await this.$bvModal.msgBoxConfirm(
        `Delete Gate Pass ${row.number}? This action cannot be undone.`,
        {
          title: 'Delete Gate Pass',
          okTitle: 'Delete',
          okVariant: 'danger',
          cancelTitle: 'Cancel',
          cancelVariant: 'outline-secondary',
          centered: true
        }
      );
      if (!confirmed) return;

      this.deletingGatePassId = row.id;
      try {
        const response = await axios.delete(`procurement/gate-passes/${row.id}`);
        this.$bvToast.toast(response.data.message || 'Gate Pass deleted successfully.', {
          title: 'Deleted', variant: 'success', solid: true
        });
        const targetPage = this.rows.length === 1 && this.page > 1 ? this.page - 1 : this.page;
        this.load(targetPage);
      } catch (error) {
        const message = this.errorMessage(error, 'Unable to delete this Gate Pass.');
        this.$bvToast.toast(message, { title: 'Delete failed', variant: 'danger', solid: true });
      } finally {
        this.deletingGatePassId = null;
      }
    },
    async deletePurchaseOrder(row) {
      const confirmed = await this.$bvModal.msgBoxConfirm(
        `Delete Purchase Order ${row.number}? Delete any related Gate Pass first. This action cannot be undone.`,
        {
          title: 'Delete Purchase Order',
          okTitle: 'Delete',
          okVariant: 'danger',
          cancelTitle: 'Cancel',
          cancelVariant: 'outline-secondary',
          centered: true
        }
      );
      if (!confirmed) return;

      this.deletingPurchaseOrderId = row.id;
      try {
        const response = await axios.delete(`procurement/purchase-orders/${row.id}`);
        this.$bvToast.toast(response.data.message || 'Purchase Order deleted successfully.', {
          title: 'Deleted', variant: 'success', solid: true
        });
        const targetPage = this.rows.length === 1 && this.page > 1 ? this.page - 1 : this.page;
        this.load(targetPage);
      } catch (error) {
        const message = this.errorMessage(error, 'Unable to delete this Purchase Order.');
        this.$bvToast.toast(message, { title: 'Delete failed', variant: 'danger', solid: true });
      } finally {
        this.deletingPurchaseOrderId = null;
      }
    },
    async downloadPdf(row) {
      this.downloadingPdfId = row.id;
      const endpoint = this.kind === 'gates'
        ? `procurement/gate-passes/${row.id}/pdf`
        : `procurement/purchase-orders/${row.id}/pdf`;
      const fallbackPrefix = this.kind === 'gates' ? 'GP-' : 'PO-';
      try {
        const response = await axios.get(endpoint, { responseType: 'blob' });
        const url = URL.createObjectURL(response.data);
        const link = document.createElement('a');
        link.href = url;
        link.download = `${row.number || (fallbackPrefix + row.id)}.pdf`;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        URL.revokeObjectURL(url);
      } catch (error) {
        const message = this.errorMessage(error, 'Unable to download PDF.');
        this.$bvToast.toast(message, { title: 'Download failed', variant: 'danger', solid: true });
      } finally {
        this.downloadingPdfId = null;
      }
    },
    detailUrl(row) {
      if (this.kind === 'orders') return '/app/procurement/purchase-orders/' + row.id;
      if (this.kind === 'gates') return '/app/procurement/gate-passes/' + row.id;
      return '/app/procurement/supplier-invoices/' + row.id;
    }
  }
};
</script>
<style scoped>
.action-icons { white-space: nowrap; }
.action-icon { width: 36px; height: 32px; display: inline-flex; align-items: center; justify-content: center; padding: 0; }
</style>
