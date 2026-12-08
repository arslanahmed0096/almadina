<template>
  <transition name="customer-drawer-slide">
    <aside
      v-if="visible"
      :id="sidebarId"
      class="customer-info-drawer"
      aria-label="Customer Information"
    >
      <div class="customer-info-drawer-header">
        <div class="d-flex align-items-center">
          <lucide-icon name="user-round" class="mr-2 text-primary" />
          <span class="font-weight-bold drawer-title">Customer Information</span>
        </div>
        <button
          type="button"
          class="customer-drawer-close"
          aria-label="Close customer information"
          @click="closeDrawer"
        >
          &times;
        </button>
      </div>

      <div class="customer-info-drawer-body px-3 py-3">
        <div v-if="loading" class="text-center py-5">
          <b-spinner variant="primary" class="mb-2"></b-spinner>
          <div class="text-muted small">Loading customer information...</div>
        </div>

        <div v-else-if="!info || !info.customer" class="text-center py-5 text-muted">
          <lucide-icon name="user-x" class="mb-2" />
          <div>Select a customer to view details.</div>
        </div>

        <div v-else class="customer-info-content">
          <!-- Customer Profile Header -->
          <div class="customer-profile-card mb-3">
            <div class="d-flex justify-content-between align-items-start">
              <div>
                <h5 class="mb-1 font-weight-bold text-dark">{{ info.customer.name }}</h5>
                <div class="small text-muted" v-if="info.customer.company_name">
                  {{ info.customer.company_name }}
                </div>
              </div>
              <span v-if="info.customer.code" class="badge badge-primary px-2 py-1">
                #{{ info.customer.code }}
              </span>
            </div>

            <div class="customer-contact-meta mt-2">
              <div v-if="info.customer.phone" class="small text-dark">
                <lucide-icon name="phone" class="mr-1 text-muted" style="width: 14px; height: 14px;" />
                {{ info.customer.phone }}
              </div>
              <div v-if="info.customer.email" class="small text-muted">
                <lucide-icon name="mail" class="mr-1" style="width: 14px; height: 14px;" />
                {{ info.customer.email }}
              </div>
              <div v-if="customerLocation" class="small text-muted">
                <lucide-icon name="map-pin" class="mr-1" style="width: 14px; height: 14px;" />
                {{ customerLocation }}
              </div>
            </div>

            <div class="mt-2 pt-2 border-top d-flex justify-content-between align-items-center">
              <span v-if="info.customer.is_royalty_eligible || Number(info.customer.points || 0) > 0" class="small text-muted">
                Loyalty Points: <strong class="text-dark">{{ formatMoney(info.customer.points) }}</strong>
              </span>
              <span v-else class="small text-muted">Standard Customer</span>
              <router-link
                :to="{ name: 'CustomerLedger', params: { id: info.customer.id } }"
                target="_blank"
                class="btn btn-xs btn-outline-primary py-0 px-2 small"
              >
                Open Ledger
              </router-link>
            </div>
          </div>

          <!-- Overdue Warning -->
          <b-alert
            v-if="Number(info.overdue_count || 0) > 0"
            show
            variant="danger"
            class="py-2 px-3 mb-3 small"
          >
            <strong>{{ info.overdue_count }} Overdue Invoice{{ info.overdue_count > 1 ? 's' : '' }}</strong>
            — Total Overdue:
            <strong>{{ currency }} {{ formatMoney(info.overdue_amount) }}</strong>
          </b-alert>

          <!-- Financial & Credit Summary Grid -->
          <div class="row mx-n1 mb-3">
            <div class="col-6 px-1 mb-2">
              <div class="metric-box">
                <div class="metric-label">Credit Limit</div>
                <div class="metric-value text-info">
                  <template v-if="Number(info.credit_limit || 0) > 0">
                    {{ currency }} {{ formatMoney(info.credit_limit) }}
                  </template>
                  <template v-else>No Limit</template>
                </div>
              </div>
            </div>

            <div class="col-6 px-1 mb-2">
              <div class="metric-box">
                <div class="metric-label">Available Credit</div>
                <div
                  class="metric-value"
                  :class="Number(info.available_credit || 0) > 0 ? 'text-success' : 'text-muted'"
                >
                  {{ currency }} {{ formatMoney(info.available_credit) }}
                </div>
              </div>
            </div>

            <div class="col-6 px-1 mb-2">
              <div class="metric-box">
                <div class="metric-label">Total Due Balance</div>
                <div
                  class="metric-value"
                  :class="Number(info.previous_balance || 0) > 0 ? 'text-danger' : 'text-success'"
                >
                  {{ currency }} {{ formatMoney(info.previous_balance) }}
                </div>
              </div>
            </div>

            <div class="col-6 px-1 mb-2">
              <div class="metric-box">
                <div class="metric-label">Net Balance</div>
                <div
                  class="metric-value"
                  :class="Number(info.net_balance || 0) > 0 ? 'text-danger' : 'text-success'"
                >
                  {{ currency }} {{ formatMoney(info.net_balance) }}
                </div>
              </div>
            </div>

            <div class="col-6 px-1">
              <div class="metric-box">
                <div class="metric-label">Opening Balance</div>
                <div class="metric-value text-dark">
                  {{ currency }} {{ formatMoney(info.opening_balance) }}
                </div>
              </div>
            </div>

            <div class="col-6 px-1">
              <div class="metric-box">
                <div class="metric-label">Invoice Due</div>
                <div
                  class="metric-value"
                  :class="Number(info.invoice_balance || 0) > 0 ? 'text-danger' : 'text-dark'"
                >
                  {{ currency }} {{ formatMoney(info.invoice_balance) }}
                </div>
              </div>
            </div>
          </div>

          <div
            v-if="Number(info.return_due || 0) > 0 || Number(info.credit_balance || 0) > 0"
            class="d-flex justify-content-between small rounded px-2 py-2 mb-3"
            style="background: #f8f9fc; border: 1px solid #e2e8f0; color: #4b5563;"
          >
            <span>Credit Used: <strong style="color: #111827;">{{ currency }} {{ formatMoney(info.credit_balance) }}</strong></span>
            <span v-if="Number(info.return_due || 0) > 0">
              Return Due: <strong style="color: #b45309;">{{ currency }} {{ formatMoney(info.return_due) }}</strong>
            </span>
          </div>

          <!-- Unpaid / Outstanding Invoices -->
          <div v-if="unpaidInvoices.length" class="mb-3">
            <div class="section-heading d-flex justify-content-between align-items-center mb-2">
              <span>Unpaid Invoices ({{ unpaidInvoices.length }})</span>
              <span class="text-danger font-weight-bold">
                {{ currency }} {{ formatMoney(info.invoice_balance) }}
              </span>
            </div>
            <div class="invoice-list">
              <div
                v-for="inv in unpaidInvoices"
                :key="'unpaid-' + inv.id"
                class="invoice-item"
                :class="{ 'invoice-item-overdue': inv.is_overdue }"
              >
                <div class="d-flex justify-content-between align-items-center">
                  <router-link
                    :to="{ name: 'detail_sale', params: { id: inv.id } }"
                    target="_blank"
                    class="font-weight-bold text-primary"
                  >
                    {{ inv.reference }}
                  </router-link>
                  <strong class="text-danger">
                    {{ currency }} {{ formatMoney(inv.outstanding_amount) }}
                  </strong>
                </div>
                <div class="d-flex justify-content-between align-items-center small text-muted mt-1">
                  <span>{{ inv.date || '-' }}</span>
                  <span v-if="inv.is_overdue" class="badge badge-danger">
                    Overdue ({{ inv.credit_due_date }})
                  </span>
                  <span v-else-if="inv.credit_due_date">
                    Due: {{ inv.credit_due_date }}
                  </span>
                </div>
              </div>
            </div>
          </div>

          <!-- Latest Invoices -->
          <div>
            <div class="section-heading mb-2">
              Latest Invoices ({{ recentInvoices.length }})
            </div>
            <div v-if="!recentInvoices.length" class="small text-muted text-center py-3 border rounded">
              No invoices found for this customer.
            </div>
            <div v-else class="invoice-list">
              <div
                v-for="inv in recentInvoices"
                :key="'recent-' + inv.id"
                class="invoice-item"
              >
                <div class="d-flex justify-content-between align-items-center">
                  <div>
                    <router-link
                      :to="{ name: 'detail_sale', params: { id: inv.id } }"
                      target="_blank"
                      class="font-weight-bold text-primary"
                    >
                      {{ inv.reference }}
                    </router-link>
                    <span class="badge ml-1" :class="statusBadgeClass(inv.statut)">
                      {{ inv.statut }}
                    </span>
                  </div>
                  <span class="small text-muted">{{ inv.date || '-' }}</span>
                </div>
                <div class="d-flex justify-content-between align-items-center small mt-1">
                  <span class="text-muted">
                    Total: <strong class="text-dark">{{ currency }} {{ formatMoney(inv.grand_total) }}</strong>
                  </span>
                  <span class="text-muted">
                    Paid: <strong class="text-success">{{ currency }} {{ formatMoney(inv.paid_amount) }}</strong>
                  </span>
                  <span>
                    Bal:
                    <strong :class="Number(inv.due || 0) > 0 ? 'text-danger' : 'text-success'">
                      {{ currency }} {{ formatMoney(inv.due) }}
                    </strong>
                  </span>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </aside>
  </transition>
</template>

<script>
export default {
  name: "CustomerInfoSidebar",
  props: {
    sidebarId: {
      type: String,
      default: "sale-customer-info-sidebar"
    },
    visible: {
      type: Boolean,
      default: false
    },
    loading: {
      type: Boolean,
      default: false
    },
    info: {
      type: Object,
      default: null
    },
    currency: {
      type: String,
      default: ""
    }
  },
  computed: {
    customerLocation() {
      const c = this.info && this.info.customer ? this.info.customer : {};
      return [c.adresse, c.city, c.country].filter(Boolean).join(", ");
    },
    unpaidInvoices() {
      return this.info && Array.isArray(this.info.invoices) ? this.info.invoices : [];
    },
    recentInvoices() {
      return this.info && Array.isArray(this.info.recent_invoices) ? this.info.recent_invoices : [];
    }
  },
  methods: {
    closeDrawer() {
      if (document.activeElement && typeof document.activeElement.blur === "function") {
        document.activeElement.blur();
      }
      this.$emit("update:visible", false);
    },
    formatMoney(value) {
      const num = Number(value || 0);
      return Number.isFinite(num)
        ? num.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })
        : "0.00";
    },
    statusBadgeClass(status) {
      if (status === "completed") return "badge-outline-success";
      if (status === "ordered") return "badge-outline-warning";
      return "badge-outline-secondary";
    }
  }
};
</script>

<style>
.main-content.sale-with-customer-sidebar {
  transition: padding-right 0.25s ease;
}

@media (min-width: 992px) {
  .main-content.sale-with-customer-sidebar.customer-sidebar-open {
    padding-right: 388px;
  }
}
</style>

<style scoped>
.customer-info-drawer {
  position: fixed;
  top: 0;
  right: 0;
  bottom: 0;
  width: 380px;
  max-width: 92vw;
  background: #ffffff;
  border-left: 1px solid #e3e6f0;
  box-shadow: -4px 0 20px rgba(0, 0, 0, 0.08);
  z-index: 1035;
  display: flex;
  flex-direction: column;
}

.customer-info-drawer-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 14px 16px;
  border-bottom: 1px solid #e9ecef;
  background: #f8f9fc;
  flex-shrink: 0;
}

.drawer-title {
  font-size: 16px;
  color: #2c3e50;
}

.customer-drawer-close {
  border: 0;
  background: transparent;
  font-size: 24px;
  line-height: 1;
  color: #6c757d;
  cursor: pointer;
  padding: 0 4px;
}

.customer-drawer-close:hover {
  color: #212529;
}

.customer-info-drawer-body {
  flex: 1 1 auto;
  overflow-y: auto;
}

.customer-drawer-slide-enter-active,
.customer-drawer-slide-leave-active {
  transition: transform 0.25s ease, opacity 0.2s ease;
}

.customer-drawer-slide-enter,
.customer-drawer-slide-leave-to {
  transform: translateX(100%);
  opacity: 0.9;
}

.customer-profile-card {
  background: #f8f9fc;
  border: 1px solid #e3e6f0;
  border-radius: 10px;
  padding: 12px 14px;
}

.metric-box {
  background: #ffffff;
  border: 1px solid #e9ecef;
  border-radius: 8px;
  padding: 10px 12px;
  height: 100%;
}

.metric-label {
  font-size: 11px;
  text-transform: uppercase;
  letter-spacing: 0.4px;
  color: #6c757d;
  margin-bottom: 3px;
}

.metric-value {
  font-size: 14px;
  font-weight: 700;
}

.section-heading {
  font-size: 12px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.4px;
  color: #495057;
}

.invoice-list {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.invoice-item {
  border: 1px solid #e9ecef;
  border-radius: 8px;
  padding: 8px 10px;
  background: #fff;
}

.invoice-item-overdue {
  border-color: #f5c6cb;
  background: #fff5f5;
}
</style>
