<template>
  <div class="main-content">
    <breadcumb page="Further Discount Reminders" folder="Purchases" />

    <div v-if="!canView" class="alert alert-danger">
      You do not have permission to view Further Discount Reminders.
    </div>

    <template v-else>
      <!-- KPI Summary Cards -->
      <b-row class="mb-3">
        <b-col lg="3" md="6" sm="12" class="mb-2">
          <div class="p-3 rounded border bg-white h-100 d-flex align-items-center justify-content-between" style="border-color: #e2e8f0 !important;">
            <div>
              <div class="small text-muted font-weight-bold">Total Pending Receivable</div>
              <div class="h4 font-weight-bold text-primary mb-0 mt-1">
                {{ currentUser.currency }} {{ formatNumber(summary.total_receivable_amount, 2) }}
              </div>
              <div class="small text-muted">{{ summary.total_reminders }} active reminder(s)</div>
            </div>
            <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 44px; height: 44px; background: #eef2ff; color: #4f46e5;">
              <lucide-icon name="percent" :size="20" />
            </div>
          </div>
        </b-col>

        <b-col lg="3" md="6" sm="12" class="mb-2">
          <div class="p-3 rounded border bg-white h-100 d-flex align-items-center justify-content-between" style="border-color: #e2e8f0 !important;">
            <div>
              <div class="small text-muted font-weight-bold">Qty / Annual Targets</div>
              <div class="h4 font-weight-bold mb-0 mt-1" style="color: #1e293b;">
                {{ summary.qty_targets_count }}
              </div>
              <div class="small text-muted">Track purchased vs target qty</div>
            </div>
            <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 44px; height: 44px; background: #ecfeff; color: #0891b2;">
              <lucide-icon name="target" :size="20" />
            </div>
          </div>
        </b-col>

        <b-col lg="3" md="6" sm="12" class="mb-2">
          <div class="p-3 rounded border bg-white h-100 d-flex align-items-center justify-content-between" style="border-color: #e2e8f0 !important;">
            <div>
              <div class="small text-muted font-weight-bold">Early Payment Discounts</div>
              <div class="h4 font-weight-bold mb-0 mt-1" style="color: #d97706;">
                {{ summary.early_payment_count }}
              </div>
              <div class="small text-muted">{{ summary.urgent_count }} urgent / due soon</div>
            </div>
            <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 44px; height: 44px; background: #fef3c7; color: #d97706;">
              <lucide-icon name="clock" :size="20" />
            </div>
          </div>
        </b-col>

        <b-col lg="3" md="6" sm="12" class="mb-2">
          <div class="p-3 rounded border bg-white h-100 d-flex align-items-center justify-content-between" style="border-color: #e2e8f0 !important;">
            <div>
              <div class="small text-muted font-weight-bold">Achieved / Qualified</div>
              <div class="h4 font-weight-bold text-success mb-0 mt-1">
                {{ summary.achieved_count }}
              </div>
              <div class="small text-muted">Ready to claim from company</div>
            </div>
            <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 44px; height: 44px; background: #dcfce7; color: #16a34a;">
              <lucide-icon name="check-circle" :size="20" />
            </div>
          </div>
        </b-col>
      </b-row>

      <!-- Filters & Table Card -->
      <b-card>
        <div class="d-flex flex-wrap align-items-center justify-content-between mb-3" style="gap: 10px;">
          <div class="d-flex flex-wrap align-items-center flex-grow-1" style="gap: 8px;">
            <b-form-input
              v-model.trim="search"
              size="sm"
              placeholder="Search model, code, alt code, purchase #, supplier, discount..."
              style="max-width: 320px;"
              @input="onSearchInput"
            />
            <b-form-select
              v-model="providerId"
              size="sm"
              style="max-width: 200px;"
              :options="supplierOptions"
              @change="onFilterChange"
            />
            <b-form-select
              v-model="conditionType"
              size="sm"
              style="max-width: 170px;"
              :options="[
                { value: 'all', text: 'All Discount Types' },
                { value: 'qty', text: 'Qty / Annual Targets' },
                { value: 'days', text: 'Early Payment Days' }
              ]"
              @change="onFilterChange"
            />
            <b-form-select
              v-model="statusFilter"
              size="sm"
              style="max-width: 160px;"
              :options="[
                { value: 'all', text: 'All Statuses' },
                { value: 'in_progress', text: 'In Progress / Pending' },
                { value: 'urgent', text: 'Urgent / Ending Soon' },
                { value: 'achieved', text: 'Achieved / Paid' },
                { value: 'expired', text: 'Expired / Missed' }
              ]"
              @change="onFilterChange"
            />
          </div>

          <div class="d-flex align-items-center" style="gap: 8px;">
            <b-form-select
              v-model.number="limit"
              size="sm"
              style="width: 105px;"
              :options="[
                { value: 10, text: 'Show 10' },
                { value: 20, text: 'Show 20' },
                { value: 30, text: 'Show 30' },
                { value: 50, text: 'Show 50' },
                { value: 100, text: 'Show 100' }
              ]"
              @change="onFilterChange"
            />
            <b-button size="sm" variant="outline-secondary" @click="fetchReminders" :disabled="isLoading">
              <lucide-icon name="refresh-cw" :size="14" class="mr-1" /> Refresh
            </b-button>
          </div>
        </div>

        <div v-if="isLoading" class="text-center py-5 text-muted">
          <b-spinner small class="mr-2" /> Loading further discount reminders...
        </div>

        <div v-else-if="!reminders.length" class="text-center py-5 text-muted border rounded">
          No purchases with further discount targets match your filters.
        </div>

        <div v-else class="table-responsive">
          <table class="table table-hover table-sm table-bordered mb-0">
            <thead class="thead-light">
              <tr>
                <th>Purchase &amp; Supplier</th>
                <th>Product Model</th>
                <th>Code / Alt Code</th>
                <th>Further Discount</th>
                <th class="text-center">Target / Due</th>
                <th class="text-center">Purchased Qty</th>
                <th>Remaining to Achieve</th>
                <th class="text-right">Pending Discount</th>
                <th class="text-center">Status</th>
                <th class="text-center">Action</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="item in reminders" :key="item.key">
                <td class="align-middle">
                  <router-link :to="{ name: 'detail_purchase', params: { id: item.purchase_id } }" class="font-weight-bold text-primary">
                    {{ item.purchase_ref }}
                  </router-link>
                  <div class="small text-muted">{{ item.purchase_date }}</div>
                  <div class="small font-weight-bold text-dark">{{ item.supplier_name }}</div>
                </td>
                <td class="align-middle font-weight-bold text-dark" style="min-width: 180px;">
                  {{ item.product_name }}
                  <div class="small text-muted font-weight-normal">Purchased: {{ formatNumber(item.purchased_qty, 0) }}</div>
                </td>
                <td class="align-middle" style="white-space: nowrap;">
                  <div class="small font-weight-bold text-dark">{{ item.product_code || '—' }}</div>
                  <div v-if="item.alt_model_number" class="small text-primary">{{ item.alt_model_number }}</div>
                  <div v-else class="small text-muted">—</div>
                </td>
                <td class="align-middle">
                  <div class="font-weight-bold text-dark">{{ item.discount_name }}</div>
                  <div class="small text-muted">
                    {{ item.discount_type === 'percentage' ? item.discount_value + '%' : currentUser.currency + ' ' + formatNumber(item.discount_value, 2) }}
                  </div>
                  <div v-if="item.condition_type === 'qty' && (item.date_from || item.date_to)" class="small text-muted">
                    {{ item.date_from || '...' }} → {{ item.date_to || '...' }}
                  </div>
                  <div v-if="item.condition_type === 'days' && item.pay_by_date" class="small text-primary">
                    Pay by: {{ item.pay_by_date }}
                  </div>
                </td>
                <td class="align-middle text-center" style="white-space: nowrap;">
                  <template v-if="item.condition_type === 'qty'">
                    <span class="font-weight-bold text-dark">{{ item.target_qty ? formatNumber(item.target_qty, 0) + ' Qty' : '—' }}</span>
                  </template>
                  <template v-else>
                    <div class="font-weight-bold text-dark">Due {{ item.due_days || 0 }}d</div>
                    <div v-if="item.early_by_days" class="small text-primary">Early {{ item.early_by_days }}d</div>
                  </template>
                </td>
                <td class="align-middle text-center">
                  <div class="font-weight-bold text-dark">{{ formatNumber(item.total_purchased_qty, 0) }}</div>
                  <div class="small text-muted">Sold: {{ formatNumber(item.sold_qty, 0) }}</div>
                </td>
                <td class="align-middle" style="min-width: 160px;">
                  <template v-if="item.condition_type === 'qty'">
                    <template v-if="item.target_qty">
                      <div class="d-flex justify-content-between small mb-1">
                        <span class="font-weight-bold" :class="item.remaining_qty === 0 ? 'text-success' : 'text-dark'">
                          {{ item.remaining_qty === 0 ? 'Target Met!' : formatNumber(item.remaining_qty, 0) + ' Qty left' }}
                        </span>
                        <span class="text-muted">{{ item.progress_percent }}%</span>
                      </div>
                      <b-progress :value="item.progress_percent || 0" :max="100" height="6px" :variant="item.remaining_qty === 0 ? 'success' : 'primary'" />
                      <div v-if="item.days_remaining !== null" class="small text-muted mt-1">
                        {{ item.days_remaining >= 0 ? item.days_remaining + ' days left' : Math.abs(item.days_remaining) + ' days overdue' }}
                      </div>
                    </template>
                    <span v-else class="small text-muted">No qty target set</span>
                  </template>
                  <template v-else>
                    <div v-if="item.status === 'achieved'" class="small font-weight-bold text-success">Paid</div>
                    <div v-else-if="item.days_remaining !== null && item.days_remaining >= 0" class="small font-weight-bold" :class="item.days_remaining <= 3 ? 'text-danger' : 'text-warning'">
                      {{ item.days_remaining }} day(s) left to pay early
                    </div>
                    <div v-else-if="item.days_remaining !== null" class="small font-weight-bold text-danger">
                      Missed by {{ Math.abs(item.days_remaining) }} day(s)
                    </div>
                    <span v-else class="small text-muted">—</span>
                  </template>
                </td>
                <td class="align-middle text-right font-weight-bold text-primary" style="white-space: nowrap;">
                  {{ currentUser.currency }} {{ formatNumber(item.discount_amount, 2) }}
                </td>
                <td class="align-middle text-center">
                  <span class="badge px-2 py-1" :class="statusBadgeClass(item.status)">
                    {{ item.status_label }}
                  </span>
                </td>
                <td class="align-middle text-center" style="white-space: nowrap;">
                  <router-link
                    :to="{ name: 'detail_purchase', params: { id: item.purchase_id } }"
                    class="btn btn-sm btn-outline-primary px-2 py-1"
                    title="View Purchase Details"
                  >
                    <lucide-icon name="eye" :size="14" />
                  </router-link>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Pagination -->
        <div v-if="totalRows > 0" class="d-flex flex-wrap justify-content-between align-items-center mt-3 pt-2 border-top" style="gap: 10px;">
          <small class="text-muted">
            Showing {{ (currentPage - 1) * limit + 1 }}–{{ Math.min(currentPage * limit, totalRows) }} of {{ totalRows }} reminder(s)
          </small>
          <b-pagination
            v-model="currentPage"
            :total-rows="totalRows"
            :per-page="limit"
            size="sm"
            class="mb-0"
            @input="fetchReminders"
          />
        </div>
      </b-card>
    </template>
  </div>
</template>

<script>
import { mapGetters } from "vuex";

export default {
  metaInfo: {
    title: "Further Discount Reminders"
  },
  data() {
    return {
      isLoading: false,
      reminders: [],
      suppliers: [],
      summary: {
        total_reminders: 0,
        total_receivable_amount: 0,
        achieved_count: 0,
        urgent_count: 0,
        qty_targets_count: 0,
        early_payment_count: 0
      },
      search: "",
      searchTimer: null,
      providerId: 0,
      conditionType: "all",
      statusFilter: "all",
      limit: 20,
      currentPage: 1,
      totalRows: 0
    };
  },
  computed: {
    ...mapGetters(["currentUserPermissions", "currentUser"]),
    canView() {
      const perms = this.currentUserPermissions || [];
      return perms.includes("further_discount_reminders");
    },
    supplierOptions() {
      return [
        { value: 0, text: "All Suppliers" },
        ...(this.suppliers || []).map(s => ({ value: s.id, text: s.name }))
      ];
    }
  },
  methods: {
    formatNumber(val, dec) {
      const num = Number(val) || 0;
      return num.toLocaleString("en-US", {
        minimumFractionDigits: dec,
        maximumFractionDigits: dec
      });
    },
    statusBadgeClass(status) {
      if (status === "achieved") return "badge-success";
      if (status === "urgent") return "badge-warning";
      if (status === "expired") return "badge-danger";
      return "badge-info";
    },
    onSearchInput() {
      if (this.searchTimer) clearTimeout(this.searchTimer);
      this.searchTimer = setTimeout(() => {
        this.currentPage = 1;
        this.fetchReminders();
      }, 300);
    },
    onFilterChange() {
      this.currentPage = 1;
      this.fetchReminders();
    },
    fetchReminders() {
      if (!this.canView) return;
      this.isLoading = true;
      axios
        .get("further-discount-reminders", {
          params: {
            search: this.search || undefined,
            provider_id: this.providerId || undefined,
            condition_type: this.conditionType,
            status: this.statusFilter,
            limit: this.limit,
            page: this.currentPage
          }
        })
        .then(res => {
          this.reminders = res.data.reminders || [];
          this.totalRows = Number(res.data.totalRows || 0);
          this.summary = res.data.summary || this.summary;
          this.suppliers = res.data.suppliers || [];
        })
        .catch(() => {
          this.reminders = [];
        })
        .finally(() => {
          this.isLoading = false;
        });
    }
  },
  created() {
    this.fetchReminders();
  },
  beforeDestroy() {
    if (this.searchTimer) clearTimeout(this.searchTimer);
  }
};
</script>
