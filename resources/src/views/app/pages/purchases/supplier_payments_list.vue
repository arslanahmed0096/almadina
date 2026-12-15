<template>
  <div class="main-content">
    <div class="spl-header mb-4">
      <div class="row align-items-center">
        <div class="col-md-7 mb-2 mb-md-0">
          <h2 class="mb-1 text-white font-weight-bold" style="font-size: 1.4rem;">
            Supplier Payment Listing
          </h2>
          <p class="mb-0" style="color: rgba(255, 255, 255, 0.88); font-size: 0.88rem;">
            Complete record of payments made to suppliers, payment source, remaining due, and next due dates
          </p>
        </div>
        <div class="col-md-5 text-md-right">
          <router-link
            v-if="currentUserPermissions && currentUserPermissions.includes('payment_purchases_add')"
            to="/app/purchases/supplier-payments"
            class="btn btn-sm mr-2"
            style="background: #ffffff; color: #0f766e; font-weight: 700; border: 0;"
          >
            <lucide-icon name="plus" class="mr-1" />
            New Supplier Payment
          </router-link>
          <b-button
            size="sm"
            style="background: rgba(255,255,255,0.16); color: #ffffff; border: 1px solid rgba(255,255,255,0.35); font-weight: 600;"
            @click="fetchListing(1)"
          >
            <lucide-icon name="refresh-cw" class="mr-1" />
            Refresh
          </b-button>
        </div>
      </div>
    </div>

    <!-- 4 KPI Cards -->
    <div class="spl-kpi-grid mb-4">
      <div class="spl-kpi-card">
        <div class="spl-kpi-icon" style="background: #0f766e;">
          <lucide-icon name="wallet" />
        </div>
        <div class="spl-kpi-body">
          <div class="spl-kpi-label">Total Paid (Filtered)</div>
          <div class="spl-kpi-value text-success">{{ currency }} {{ formatMoney(kpis.total_paid_filtered) }}</div>
          <div class="spl-kpi-sub">{{ kpis.payments_count }} payment(s) recorded</div>
        </div>
      </div>

      <div class="spl-kpi-card">
        <div class="spl-kpi-icon" style="background: #2563eb;">
          <lucide-icon name="check-circle" />
        </div>
        <div class="spl-kpi-body">
          <div class="spl-kpi-label">Suppliers Paid</div>
          <div class="spl-kpi-value" style="color: #1d4ed8;">{{ kpis.suppliers_paid_count }}</div>
          <div class="spl-kpi-sub">Unique suppliers in list</div>
        </div>
      </div>

      <div class="spl-kpi-card">
        <div class="spl-kpi-icon" style="background: #dc2626;">
          <lucide-icon name="alert-triangle" />
        </div>
        <div class="spl-kpi-body">
          <div class="spl-kpi-label">Remaining Due (Listed Suppliers)</div>
          <div class="spl-kpi-value text-danger">{{ currency }} {{ formatMoney(kpis.total_remaining_due) }}</div>
          <div class="spl-kpi-sub">Bills + Opening Balance</div>
        </div>
      </div>

      <div class="spl-kpi-card">
        <div class="spl-kpi-icon" style="background: #7c3aed;">
          <lucide-icon name="calendar" />
        </div>
        <div class="spl-kpi-body">
          <div class="spl-kpi-label">Paid Today / This Month</div>
          <div class="spl-kpi-value" style="color: #6d28d9;">{{ currency }} {{ formatMoney(kpis.paid_today) }}</div>
          <div class="spl-kpi-sub">This Month: <strong>{{ currency }} {{ formatMoney(kpis.paid_this_month) }}</strong></div>
        </div>
      </div>
    </div>

    <!-- Filters & Listing Table -->
    <b-card class="shadow-sm border-0">
      <b-row class="mb-3 align-items-end">
        <b-col lg="3" md="6" class="mb-2">
          <label class="small font-weight-bold text-muted mb-1">Search</label>
          <b-form-input
            v-model="filters.search"
            size="sm"
            placeholder="Supplier, ref, cheque, bank, notes..."
            @input="onSearchInput"
          />
        </b-col>
        <b-col lg="3" md="6" class="mb-2">
          <label class="small font-weight-bold text-muted mb-1">Supplier</label>
          <v-select
            v-model="filters.provider_id"
            :reduce="o => o.id"
            :options="providers"
            label="name"
            placeholder="All Suppliers"
            :clearable="true"
            class="spl-select"
            @input="fetchListing(1)"
          />
        </b-col>
        <b-col lg="2" md="4" class="mb-2">
          <label class="small font-weight-bold text-muted mb-1">Payment Source</label>
          <v-select
            v-model="filters.payment_method_id"
            :reduce="o => o.id"
            :options="paymentMethods"
            label="name"
            placeholder="All Sources"
            :clearable="true"
            class="spl-select"
            @input="fetchListing(1)"
          />
        </b-col>
        <b-col lg="2" md="4" class="mb-2">
          <label class="small font-weight-bold text-muted mb-1">From Date</label>
          <b-form-input v-model="filters.from_date" type="date" size="sm" @change="fetchListing(1)" />
        </b-col>
        <b-col lg="2" md="4" class="mb-2">
          <label class="small font-weight-bold text-muted mb-1">To Date</label>
          <div class="d-flex" style="gap: 6px;">
            <b-form-input v-model="filters.to_date" type="date" size="sm" @change="fetchListing(1)" />
            <b-button size="sm" variant="outline-secondary" @click="resetFilters" title="Reset filters">
              <lucide-icon name="x" />
            </b-button>
          </div>
        </b-col>
      </b-row>

      <div v-if="loading" class="text-center py-5 text-muted">
        <div class="spinner spinner-primary mr-2"></div>
        Loading supplier payments...
      </div>

      <div v-else class="table-responsive">
        <table class="table table-hover table-bordered table-sm mb-0 align-middle">
          <thead style="background: #f8f9fc; color: #1f2937;">
            <tr>
              <th>Date &amp; Ref</th>
              <th>Paid To (Supplier)</th>
              <th class="text-right">Amount Paid</th>
              <th>Paid Through (Source)</th>
              <th class="text-right">Remaining Due</th>
              <th>Next Due Date</th>
              <th>Recorded By &amp; Notes</th>
              <th class="text-center" style="width: 90px;">Action</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="!items.length">
              <td colspan="8" class="text-center text-muted py-4">
                No supplier payments found for the selected filters.
              </td>
            </tr>
            <tr v-for="row in items" :key="row.key">
              <td class="text-nowrap">
                <div class="font-weight-bold text-dark">{{ row.payment_date }}</div>
                <div class="small text-muted">{{ row.reference }}</div>
              </td>
              <td>
                <div class="font-weight-bold" style="color: #0f766e;">{{ row.provider_name }}</div>
                <div class="small text-muted">
                  <span v-if="row.provider_phone">{{ row.provider_phone }}</span>
                  <span v-if="row.provider_city"> · {{ row.provider_city }}</span>
                </div>
                <div v-if="row.allocated_refs && row.allocated_refs.length" class="mt-1 d-flex flex-wrap" style="gap: 4px;">
                  <span
                    v-for="(ref, idx) in row.allocated_refs.slice(0, 3)"
                    :key="idx"
                    class="spl-bill-pill"
                  >{{ ref }}</span>
                  <span v-if="row.allocated_refs.length > 3" class="spl-bill-pill">
                    +{{ row.allocated_refs.length - 3 }} more
                  </span>
                </div>
              </td>
              <td class="text-right text-nowrap">
                <div class="font-weight-bold text-success" style="font-size: 0.95rem;">
                  {{ currency }} {{ formatMoney(row.amount) }}
                </div>
              </td>
              <td>
                <span class="spl-source-pill">{{ row.payment_method }}</span>
                <div v-if="row.source_details" class="small text-muted mt-1">
                  {{ row.source_details }}
                </div>
              </td>
              <td class="text-right text-nowrap">
                <div
                  class="font-weight-bold"
                  :class="row.remaining_due > 0 ? 'text-danger' : 'text-success'"
                >
                  {{ currency }} {{ formatMoney(row.remaining_due) }}
                </div>
                <div v-if="row.opening_balance > 0" class="small text-muted" style="font-size: 0.72rem;">
                  Bills: {{ formatMoney(row.bills_due) }} · OB: {{ formatMoney(row.opening_balance) }}
                </div>
              </td>
              <td class="text-nowrap">
                <template v-if="row.next_due_date">
                  <div class="font-weight-bold" :class="row.is_overdue ? 'text-danger' : 'text-dark'">
                    {{ row.next_due_date }}
                  </div>
                  <span v-if="row.is_overdue" class="badge badge-danger" style="font-size: 0.68rem;">
                    Overdue
                  </span>
                  <span v-else class="badge badge-info" style="font-size: 0.68rem;">
                    Upcoming
                  </span>
                  <div v-if="row.is_overdue && row.next_upcoming_due_date" class="small text-muted mt-1" style="font-size: 0.72rem;">
                    Next: {{ row.next_upcoming_due_date }}
                  </div>
                </template>
                <span v-else class="text-muted small">Settled / No Due</span>
              </td>
              <td class="small" style="max-width: 220px;">
                <div class="font-weight-bold text-dark">{{ row.recorded_by }}</div>
                <div v-if="row.notes" class="text-muted text-truncate" :title="row.notes">
                  {{ row.notes }}
                </div>
              </td>
              <td class="text-center text-nowrap">
                <router-link
                  :to="`/app/People/suppliers/${row.provider_id}/ledger`"
                  class="btn btn-sm btn-outline-primary"
                  style="font-size: 0.75rem; padding: 2px 8px;"
                >
                  Ledger
                </router-link>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Bottom Bar: Per Page + Centered Pagination -->
      <div class="d-flex flex-wrap align-items-center justify-content-between mt-3" style="gap: 10px;">
        <div class="d-flex align-items-center" style="gap: 8px;">
          <span class="small text-muted">Rows:</span>
          <b-form-select
            v-model="perPage"
            size="sm"
            :options="[
              { value: 10, text: '10' },
              { value: 25, text: '25' },
              { value: 50, text: '50' },
              { value: 100, text: '100' }
            ]"
            style="width: 76px;"
            @change="fetchListing(1)"
          />
          <span class="small text-muted">
            Page {{ meta.current_page }} of {{ meta.last_page }} ({{ meta.total }} payment(s))
          </span>
        </div>

        <div class="mx-auto">
          <b-pagination
            v-if="meta.total > meta.per_page"
            v-model="meta.current_page"
            :total-rows="meta.total"
            :per-page="meta.per_page"
            size="sm"
            class="mb-0"
            @change="p => fetchListing(p)"
          />
        </div>

        <div style="min-width: 120px;"></div>
      </div>
    </b-card>
  </div>
</template>

<script>
import { mapGetters } from "vuex";

export default {
  metaInfo: {
    title: "Supplier Payment Listing"
  },
  data() {
    return {
      loading: true,
      searchTimer: null,
      perPage: 10,
      filters: {
        search: "",
        provider_id: null,
        payment_method_id: null,
        from_date: "",
        to_date: ""
      },
      kpis: {
        total_paid_filtered: 0,
        payments_count: 0,
        suppliers_paid_count: 0,
        total_remaining_due: 0,
        paid_today: 0,
        paid_this_month: 0
      },
      items: [],
      meta: {
        current_page: 1,
        last_page: 1,
        per_page: 10,
        total: 0
      },
      providers: [],
      paymentMethods: []
    };
  },
  computed: {
    ...mapGetters(["currentUser", "currentUserPermissions"]),
    currency() {
      return (this.currentUser && this.currentUser.currency) || "Rs";
    }
  },
  mounted() {
    this.fetchListing(1);
  },
  beforeDestroy() {
    if (this.searchTimer) clearTimeout(this.searchTimer);
  },
  methods: {
    formatMoney(val) {
      const n = Number(val || 0);
      return n.toLocaleString("en-US", {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
      });
    },
    onSearchInput() {
      if (this.searchTimer) clearTimeout(this.searchTimer);
      this.searchTimer = setTimeout(() => {
        this.fetchListing(1);
      }, 300);
    },
    resetFilters() {
      this.filters = {
        search: "",
        provider_id: null,
        payment_method_id: null,
        from_date: "",
        to_date: ""
      };
      this.fetchListing(1);
    },
    fetchListing(page = 1) {
      this.loading = true;
      const params = {
        page,
        per_page: this.perPage
      };
      if (this.filters.search) params.search = this.filters.search;
      if (this.filters.provider_id) params.provider_id = this.filters.provider_id;
      if (this.filters.payment_method_id) params.payment_method_id = this.filters.payment_method_id;
      if (this.filters.from_date) params.from_date = this.filters.from_date;
      if (this.filters.to_date) params.to_date = this.filters.to_date;

      axios
        .get("supplier-payments/listing", { params })
        .then(res => {
          const d = res.data || {};
          this.kpis = d.kpis || this.kpis;
          this.items = d.items || [];
          this.meta = d.meta || this.meta;
          this.providers = d.providers || [];
          this.paymentMethods = d.payment_methods || [];
        })
        .catch(() => {
          this.$bvToast.toast("Failed to load supplier payment listing.", {
            title: "Error",
            variant: "danger",
            solid: true
          });
        })
        .finally(() => {
          this.loading = false;
        });
    }
  }
};
</script>

<style scoped>
.spl-header {
  background: linear-gradient(135deg, #0f766e 0%, #115e59 100%);
  border-radius: 12px;
  padding: 18px 22px;
  box-shadow: 0 4px 14px rgba(15, 118, 110, 0.22);
}

.spl-kpi-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 14px;
}

.spl-kpi-card {
  display: flex;
  align-items: center;
  gap: 14px;
  background: #ffffff;
  border: 1px solid #e2e8f0;
  border-radius: 12px;
  padding: 15px 16px;
  box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
}

.spl-kpi-icon {
  width: 46px;
  height: 46px;
  border-radius: 11px;
  display: flex;
  align-items: center;
  justify-content: center;
  color: #ffffff;
  flex-shrink: 0;
}

.spl-kpi-label {
  font-size: 0.78rem;
  font-weight: 600;
  color: #64748b;
}

.spl-kpi-value {
  font-size: 1.25rem;
  font-weight: 800;
  color: #1e293b;
  line-height: 1.25;
}

.spl-kpi-sub {
  font-size: 0.74rem;
  color: #64748b;
  margin-top: 2px;
}

.spl-source-pill {
  display: inline-block;
  background: #eff6ff;
  color: #1d4ed8;
  border: 1px solid #bfdbfe;
  border-radius: 5px;
  padding: 2px 8px;
  font-size: 0.75rem;
  font-weight: 700;
}

.spl-bill-pill {
  display: inline-block;
  background: #f1f5f9;
  color: #334155;
  border: 1px solid #cbd5e1;
  border-radius: 4px;
  padding: 1px 6px;
  font-size: 0.7rem;
  font-weight: 600;
}

@media (max-width: 1100px) {
  .spl-kpi-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 576px) {
  .spl-kpi-grid {
    grid-template-columns: 1fr;
  }
}
</style>

<style>
.spl-select .vs__dropdown-toggle {
  min-height: 31px;
  font-size: 0.84rem;
  border-color: #ced4da;
}
.spl-select .vs__dropdown-menu {
  min-width: 260px;
  z-index: 1050;
}
</style>
