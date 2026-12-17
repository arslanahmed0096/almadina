<template>
  <div class="main-content">
    <div v-if="loading" class="loading_page spinner spinner-primary mr-3"></div>

    <div
      v-else-if="!loading && currentUserPermissions && currentUserPermissions.includes('dashboard')"
      class="dashboard-static dashboard-page-root"
      :class="{ 'dashboard-static--mobile-app': isMobileViewport }"
      :style="dashboardFontStyle"
    >
      <template v-for="sectionId in orderedDashboardSections">
        <!-- Header + mobile quick modules (modules directly under header) -->
        <template v-if="sectionId === 'header'">
          <div :key="'hdr-' + sectionId" class="dashboard-header mb-3">
            <div class="row align-items-center">
              <div class="col-lg-3 col-md-4 dashboard-header-titles">
                <h2 class="mb-1 text-dark">{{ $t('dashboard') }}</h2>
                <p class="welcome-text mb-0">{{ $t('Welcome_back_message', { username: currentUser.username }) }}</p>
              </div>
              <div class="col-lg-9 col-md-8 text-right dashboard-header-filters-col">
                <div class="dashboard-header-filters d-flex align-items-center justify-content-end gap-2 flex-wrap">
                  <div class="warehouse-filter">
                    <v-select
                      @input="Selected_Warehouse"
                      v-model="warehouse_id"
                      :reduce="option => option.value"
                      :placeholder="$t('Filter_by_warehouse')"
                      :options="warehouseOptions"
                      :clearable="true"
                    >
                      <template v-slot:option="option">
                        <lucide-icon class="mr-2 warehouse-option-icon" name="home" />
                        <span class="warehouse-option-label" :title="option.label">{{ option.label }}</span>
                      </template>
                      <template v-slot:selected-option="option">
                        <lucide-icon class="mr-2 warehouse-option-icon" name="home" />
                        <span class="warehouse-selected-label" :title="option ? option.label : $t('Filter_by_warehouse')">{{ option ? option.label : $t('Filter_by_warehouse') }}</span>
                      </template>
                    </v-select>
                  </div>
                  <div class="dashboard-period-filter" role="group" aria-label="Dashboard period">
                    <button
                      type="button"
                      :class="['dashboard-period-btn', { active: periodMode === 'daily' }]"
                      @click="setDashboardPeriod('daily')"
                    >Daily</button>
                    <button
                      type="button"
                      :class="['dashboard-period-btn', { active: periodMode === 'monthly' }]"
                      @click="setDashboardPeriod('monthly')"
                    >Monthly</button>
                  </div>
                  <div class="date-range-filter">
                    <date-range-picker
                      v-model="dateRange"
                      :locale-data="locale"
                      :ranges="datePickerRanges"
                      :autoApply="true"
                      :showDropdowns="true"
                      :opens="'left'"
                      :drops="'down'"
                      @update="Submit_filter_dateRange"
                    >
                      <template v-slot:input="picker">
                        <button type="button" class="date-picker-header-btn">
                          <lucide-icon class="mr-2" name="calendar-days" />
                          <span>{{ fmt(picker.startDate) }} - {{ fmt(picker.endDate) }}</span>
                        </button>
                      </template>
                    </date-range-picker>
                  </div>
                </div>
              </div>
            </div>
          </div>
          <section
            :key="'mq-' + sectionId"
            class="dashboard-mobile-only mobile-quick-modules"
            aria-label="Quick modules"
          >
            <div class="mobile-module-grid">
              <router-link
                v-for="mod in mobileQuickModules"
                :key="mod.key"
                :to="mod.to"
                class="mobile-module-tile ripple-touch"
              >
                <div class="mobile-module-icon" :class="mod.toneClass">
                  <lucide-icon :name="mod.iconName" />
                </div>
                <span class="mobile-module-label">{{ mod.label }}</span>
              </router-link>
            </div>
          </section>
        </template>

        <!-- Stat cards row 1 -->
        <b-row v-else-if="sectionId === 'stat_cards_1'" :key="sectionId" class="mb-3 align-items-stretch dashboard-mobile-stat-grid">
          <b-col md="3" sm="6" class="mb-3 mb-md-0">
            <router-link to="/app/sales/list" class="stat-card sales-card h-100">
              <div class="stat-card-icon"><lucide-icon name="shopping-cart" /></div>
              <div class="stat-card-content">
                <p class="stat-card-label">{{ $t('Sales') }} · {{ summaryPeriodLabel }}</p>
                <h3 class="stat-card-value">{{ formatPriceWithSymbol(currentUser && currentUser.currency, report_today.today_sales || 0, 2) }}</h3>
              </div>
            </router-link>
          </b-col>
          <b-col md="3" sm="6" class="mb-3 mb-md-0">
            <router-link to="/app/purchases/list" class="stat-card purchases-card h-100">
              <div class="stat-card-icon"><lucide-icon name="shopping-cart" /></div>
              <div class="stat-card-content">
                <p class="stat-card-label">{{ $t('Purchases') }} · {{ summaryPeriodLabel }}</p>
                <h3 class="stat-card-value">{{ formatPriceWithSymbol(currentUser && currentUser.currency, report_today.today_purchases || 0, 2) }}</h3>
              </div>
            </router-link>
          </b-col>
          <b-col md="3" sm="6" class="mb-3 mb-md-0">
            <router-link to="/app/sale_return/list" class="stat-card returns-card h-100">
              <div class="stat-card-icon"><lucide-icon name="chevron-right" /></div>
              <div class="stat-card-content">
                <p class="stat-card-label">{{ $t('SalesReturn') }} · {{ summaryPeriodLabel }}</p>
                <h3 class="stat-card-value">{{ formatPriceWithSymbol(currentUser && currentUser.currency, report_today.return_sales || 0, 2) }}</h3>
              </div>
            </router-link>
          </b-col>
          <b-col md="3" sm="6" class="mb-3 mb-md-0">
            <router-link to="/app/purchase_return/list" class="stat-card revenue-card h-100">
              <div class="stat-card-icon"><lucide-icon name="chevron-left" /></div>
              <div class="stat-card-content">
                <p class="stat-card-label">{{ $t('PurchasesReturn') }} · {{ summaryPeriodLabel }}</p>
                <h3 class="stat-card-value">{{ formatPriceWithSymbol(currentUser && currentUser.currency, report_today.return_purchases || 0, 2) }}</h3>
              </div>
            </router-link>
          </b-col>
        </b-row>

        <!-- Stat cards row 2 -->
        <b-row v-else-if="sectionId === 'stat_cards_2'" :key="sectionId" class="mb-3 align-items-stretch dashboard-mobile-stat-grid">
          <b-col md="3" sm="6" class="mb-3 mb-md-0">
            <router-link to="/app/sales/list" class="stat-card sales-due-card h-100">
              <div class="stat-card-icon"><lucide-icon name="banknote" /></div>
              <div class="stat-card-content">
                <p class="stat-card-label">{{ $t('Sales_Due') }} · {{ summaryPeriodLabel }}</p>
                <h3 class="stat-card-value">{{ formatPriceWithSymbol(currentUser && currentUser.currency, report_today.sales_due || 0, 2) }}</h3>
              </div>
            </router-link>
          </b-col>
          <b-col md="3" sm="6" class="mb-3 mb-md-0">
            <router-link to="/app/purchases/list" class="stat-card purchase-due-card h-100">
              <div class="stat-card-icon"><lucide-icon name="wallet" /></div>
              <div class="stat-card-content">
                <p class="stat-card-label">{{ $t('Total_Purchase_Due') }} · {{ summaryPeriodLabel }}</p>
                <h3 class="stat-card-value">{{ formatPriceWithSymbol(currentUser && currentUser.currency, report_today.purchase_due || 0, 2) }}</h3>
              </div>
            </router-link>
          </b-col>
          <b-col md="3" sm="6" class="mb-3 mb-md-0">
            <router-link to="/app/sales/list" class="stat-card invoices-card h-100">
              <div class="stat-card-icon"><lucide-icon name="file-text" /></div>
              <div class="stat-card-content">
                <p class="stat-card-label">{{ $t('Invoice') }} · {{ summaryPeriodLabel }}</p>
                <h3 class="stat-card-value">{{ report_today.today_invoices ? report_today.today_invoices : 0 }}</h3>
              </div>
            </router-link>
          </b-col>
          <b-col md="3" sm="6" class="mb-3 mb-md-0">
            <router-link to="/app/reports/profit_and_loss" class="stat-card profit-card h-100">
              <div class="stat-card-icon"><lucide-icon name="banknote" /></div>
              <div class="stat-card-content">
                <p class="stat-card-label">{{ $t('Profit') }} · {{ summaryPeriodLabel }}</p>
                <h3 class="stat-card-value">{{ formatPriceWithSymbol(currentUser && currentUser.currency, report_today.today_profit || 0, 2) }}</h3>
              </div>
            </router-link>
          </b-col>
        </b-row>

        <!-- Table: Detailed Supplier Aging & Morning Payment Plan -->
        <b-row v-else-if="sectionId === 'table_supplier_aging'" :key="sectionId" class="mb-3">
          <b-col cols="12">
            <div class="table-card supplier-aging-dashboard-card">
              <div class="table-card-header flex-wrap" style="gap: 0.75rem;">
                <div>
                  <h4 class="table-card-title">Supplier Aging &amp; Payment Plan</h4>
                  <small class="text-muted">
                    As of {{ supplierAging.as_of }} · Companies payable today &amp; overdue invoice details
                  </small>
                </div>
                <div class="d-flex align-items-center flex-wrap" style="gap: 0.65rem;">
                  <div class="dashboard-due-search-wrap">
                    <lucide-icon name="search" class="dashboard-due-search-icon" />
                    <input
                      v-model.trim="supplierAgingSearch"
                      type="text"
                      class="form-control form-control-sm dashboard-due-search-input"
                      placeholder="Search company, phone, invoice, branch..."
                      aria-label="Search supplier aging"
                    />
                    <button
                      v-if="supplierAgingSearch"
                      type="button"
                      class="dashboard-due-search-clear"
                      title="Clear search"
                      aria-label="Clear search"
                      @click="supplierAgingSearch = ''"
                    >&times;</button>
                  </div>
                  <button
                    v-if="filteredSupplierAgingRows.length"
                    type="button"
                    class="btn btn-sm btn-outline-secondary"
                    @click="toggleExpandAllSuppliers"
                  >
                    {{ allSuppliersExpanded ? 'Collapse All' : 'Expand All Details' }}
                  </button>
                  <router-link to="/app/reports/supplier_aging" class="table-card-link">
                    Full Aging Report <lucide-icon name="arrow-right" />
                  </router-link>
                </div>
              </div>

              <!-- Interactive Summary / Filter Strip -->
              <div class="supplier-aging-kpi-strip">
                <button
                  type="button"
                  class="sa-kpi-pill sa-kpi-pill--today"
                  :class="{ active: supplierAgingFilter === 'due_today' }"
                  @click="supplierAgingFilter = 'due_today'"
                >
                  <span class="sa-kpi-label">Due Today ({{ supplierAging.summary.due_today_suppliers }} Co.)</span>
                  <span class="sa-kpi-amount">{{ formatPriceWithSymbol(currentUser && currentUser.currency, supplierAging.summary.due_today_amount || 0, 2) }}</span>
                  <span class="sa-kpi-meta">{{ supplierAging.summary.due_today_invoices }} invoice(s)</span>
                </button>
                <button
                  type="button"
                  class="sa-kpi-pill sa-kpi-pill--urgent"
                  :class="{ active: supplierAgingFilter === 'payable_now' }"
                  @click="supplierAgingFilter = 'payable_now'"
                >
                  <span class="sa-kpi-label">Payable Now · Today + Overdue ({{ supplierAging.summary.payable_now_suppliers }} Co.)</span>
                  <span class="sa-kpi-amount">{{ formatPriceWithSymbol(currentUser && currentUser.currency, supplierAging.summary.payable_now_amount || 0, 2) }}</span>
                  <span class="sa-kpi-meta">{{ supplierAging.summary.payable_now_invoices }} invoice(s)</span>
                </button>
                <button
                  type="button"
                  class="sa-kpi-pill sa-kpi-pill--overdue"
                  :class="{ active: supplierAgingFilter === 'overdue' }"
                  @click="supplierAgingFilter = 'overdue'"
                >
                  <span class="sa-kpi-label">Overdue Only ({{ supplierAging.summary.overdue_suppliers }} Co.)</span>
                  <span class="sa-kpi-amount">{{ formatPriceWithSymbol(currentUser && currentUser.currency, supplierAging.summary.overdue_amount || 0, 2) }}</span>
                  <span class="sa-kpi-meta">{{ supplierAging.summary.overdue_invoices }} invoice(s)</span>
                </button>
                <button
                  type="button"
                  class="sa-kpi-pill sa-kpi-pill--upcoming"
                  :class="{ active: supplierAgingFilter === 'upcoming_7d' }"
                  @click="supplierAgingFilter = 'upcoming_7d'"
                >
                  <span class="sa-kpi-label">Next 7 Days</span>
                  <span class="sa-kpi-amount">{{ formatPriceWithSymbol(currentUser && currentUser.currency, supplierAging.summary.upcoming_7d_amount || 0, 2) }}</span>
                  <span class="sa-kpi-meta">{{ supplierAging.summary.upcoming_7d_invoices }} invoice(s)</span>
                </button>
                <button
                  type="button"
                  class="sa-kpi-pill sa-kpi-pill--all"
                  :class="{ active: supplierAgingFilter === 'all' }"
                  @click="supplierAgingFilter = 'all'"
                >
                  <span class="sa-kpi-label">All Outstanding ({{ supplierAging.summary.total_suppliers }} Co.)</span>
                  <span class="sa-kpi-amount">{{ formatPriceWithSymbol(currentUser && currentUser.currency, supplierAging.summary.total_outstanding || 0, 2) }}</span>
                  <span class="sa-kpi-meta">{{ supplierAging.summary.total_invoices }} invoice(s)</span>
                </button>
              </div>

              <!-- Company & Expandable Invoice Detail Table -->
              <div class="dashboard-transaction-table-wrap supplier-aging-table-wrap">
                <table class="table table-hover dashboard-transaction-table mb-0">
                  <thead>
                    <tr>
                      <th style="width: 36px;"></th>
                      <th>Company (Supplier)</th>
                      <th>Branch(es)</th>
                      <th class="text-right">Due Today</th>
                      <th class="text-right">Overdue</th>
                      <th class="text-right">Total Payable</th>
                      <th>Earliest Due / Status</th>
                      <th class="text-center">Details</th>
                    </tr>
                  </thead>
                  <tbody v-for="supplier in filteredSupplierAgingRows" :key="'sa-' + supplier.supplier_id">
                    <tr
                      class="sa-company-row"
                      :class="{
                        'sa-company-row--today': supplier.due_today_count > 0,
                        'sa-company-row--expanded': isSupplierExpanded(supplier.supplier_id)
                      }"
                      @click="toggleSupplierExpanded(supplier.supplier_id)"
                    >
                      <td class="text-center">
                        <lucide-icon :name="isSupplierExpanded(supplier.supplier_id) ? 'chevron-down' : 'chevron-right'" />
                      </td>
                      <td>
                        <div class="font-weight-semibold text-dark">{{ supplier.supplier_name }}</div>
                        <small class="text-muted">
                          {{ supplier.supplier_phone }} · {{ supplier.visible_invoices.length }} invoice{{ supplier.visible_invoices.length === 1 ? '' : 's' }}
                          <span v-if="supplier.opening_balance > 0">
                            · Opening Bal: {{ formatPriceWithSymbol(currentUser && currentUser.currency, supplier.opening_balance, 2) }}
                          </span>
                        </small>
                      </td>
                      <td>
                        <div v-if="supplier.branch_list && supplier.branch_list.length" class="d-flex flex-wrap" style="gap: 0.25rem;">
                          <span
                            v-for="b in supplier.branch_list"
                            :key="supplier.supplier_id + '-' + b"
                            class="badge badge-outline-secondary"
                          >{{ b }}</span>
                        </div>
                        <span v-else class="text-muted">-</span>
                      </td>
                      <td class="text-right text-nowrap font-weight-bold" :class="supplier.due_today_amount > 0 ? 'text-warning' : 'text-muted'">
                        {{ formatPriceWithSymbol(currentUser && currentUser.currency, supplier.due_today_amount, 2) }}
                      </td>
                      <td class="text-right text-nowrap font-weight-bold" :class="supplier.overdue_amount > 0 ? 'text-danger' : 'text-muted'">
                        <div>{{ formatPriceWithSymbol(currentUser && currentUser.currency, supplier.overdue_amount, 2) }}</div>
                        <small v-if="supplier.max_days_overdue > 0" class="text-danger font-weight-normal">
                          up to {{ supplier.max_days_overdue }}d overdue
                        </small>
                      </td>
                      <td class="text-right text-nowrap font-weight-bold text-dark">
                        {{ formatPriceWithSymbol(currentUser && currentUser.currency, supplier.visible_total, 2) }}
                      </td>
                      <td class="text-nowrap">
                        <span v-if="supplier.due_today_count > 0" class="badge badge-warning mr-1">Due Today</span>
                        <span v-if="supplier.overdue_count > 0" class="badge badge-danger mr-1">{{ supplier.overdue_count }} Overdue</span>
                        <span v-if="!supplier.due_today_count && !supplier.overdue_count" class="badge badge-info mr-1">Upcoming</span>
                        <div class="small text-muted mt-1">{{ supplier.earliest_due_date }}</div>
                      </td>
                      <td class="text-center text-nowrap" @click.stop>
                        <button
                          type="button"
                          class="btn btn-sm btn-outline-primary mr-1"
                          @click="toggleSupplierExpanded(supplier.supplier_id)"
                        >
                          {{ isSupplierExpanded(supplier.supplier_id) ? 'Hide' : 'Details' }}
                        </button>
                      </td>
                    </tr>

                    <!-- Expanded Invoice Breakdown Sub-Table -->
                    <tr v-if="isSupplierExpanded(supplier.supplier_id)" class="sa-detail-row">
                      <td colspan="8" class="p-0">
                        <div class="sa-detail-box">
                          <table class="table table-sm table-bordered mb-0 sa-subtable">
                            <thead>
                              <tr>
                                <th>Purchase Ref</th>
                                <th>Branch</th>
                                <th>Purchase Date</th>
                                <th>Due Date</th>
                                <th>Age / Status</th>
                                <th class="text-right">Invoice Total</th>
                                <th class="text-right">Paid</th>
                                <th class="text-right">Payable Due</th>
                              </tr>
                            </thead>
                            <tbody>
                              <tr
                                v-for="inv in supplier.visible_invoices"
                                :key="inv.purchase_id"
                                :class="{
                                  'sa-inv-today': inv.is_due_today,
                                  'sa-inv-overdue': inv.is_overdue
                                }"
                              >
                                <td class="text-nowrap">
                                  <a
                                    :href="'/app/purchases/detail/' + inv.purchase_id"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="font-weight-semibold text-primary"
                                  >{{ inv.reference }}</a>
                                  <small v-if="inv.invoice_no" class="d-block text-muted">Inv#: {{ inv.invoice_no }}</small>
                                </td>
                                <td>{{ inv.warehouse_name }}</td>
                                <td class="text-nowrap">{{ inv.purchase_date }}</td>
                                <td class="text-nowrap">
                                  <strong>{{ inv.due_date }}</strong>
                                  <small class="d-block text-muted">{{ inv.payment_terms_days }}d terms</small>
                                </td>
                                <td class="text-nowrap">
                                  <span
                                    class="badge"
                                    :class="inv.is_due_today ? 'badge-warning' : (inv.is_overdue ? 'badge-danger' : 'badge-info')"
                                  >{{ inv.status_label }}</span>
                                  <small class="d-block text-muted">Age: {{ inv.invoice_age_days }} days</small>
                                </td>
                                <td class="text-right text-nowrap">{{ formatPriceWithSymbol(currentUser && currentUser.currency, inv.grand_total, 2) }}</td>
                                <td class="text-right text-nowrap text-success">{{ formatPriceWithSymbol(currentUser && currentUser.currency, inv.paid_amount, 2) }}</td>
                                <td class="text-right text-nowrap font-weight-bold text-danger">
                                  {{ formatPriceWithSymbol(currentUser && currentUser.currency, inv.outstanding, 2) }}
                                </td>
                              </tr>
                            </tbody>
                          </table>
                        </div>
                      </td>
                    </tr>
                  </tbody>

                  <tbody v-if="!filteredSupplierAgingRows.length">
                    <tr>
                      <td colspan="8" class="text-center text-muted py-4">
                        <template v-if="supplierAgingSearch">No matching supplier invoices found for "{{ supplierAgingSearch }}".</template>
                        <template v-else-if="supplierAgingFilter === 'due_today'">
                          No supplier invoices are due specifically today ({{ supplierAging.as_of }}).
                          <a href="#" class="ml-1 font-weight-semibold" @click.prevent="supplierAgingFilter = 'payable_now'">Show overdue &amp; payable now</a>
                        </template>
                        <template v-else>No outstanding supplier invoices found for this filter.</template>
                      </td>
                    </tr>
                  </tbody>

                  <tfoot v-if="filteredSupplierAgingRows.length">
                    <tr class="font-weight-bold sa-footer-row">
                      <td colspan="3">
                        Total ({{ filteredSupplierAgingRows.length }} {{ filteredSupplierAgingRows.length === 1 ? 'Company' : 'Companies' }})
                      </td>
                      <td class="text-right text-nowrap text-warning">
                        {{ formatPriceWithSymbol(currentUser && currentUser.currency, supplierAgingVisibleTotals.due_today, 2) }}
                      </td>
                      <td class="text-right text-nowrap text-danger">
                        {{ formatPriceWithSymbol(currentUser && currentUser.currency, supplierAgingVisibleTotals.overdue, 2) }}
                      </td>
                      <td class="text-right text-nowrap">
                        {{ formatPriceWithSymbol(currentUser && currentUser.currency, supplierAgingVisibleTotals.payable, 2) }}
                      </td>
                      <td colspan="2"></td>
                    </tr>
                  </tfoot>
                </table>
              </div>
            </div>
          </b-col>
        </b-row>

        <!-- Daily Sales & Sale Returns (legacy id preserves saved widget ordering) -->
        <b-row v-else-if="sectionId === 'chart_sales_purchases'" :key="sectionId" class="mb-3 align-items-stretch">
          <b-col lg="6" cols="12" class="mb-3 mb-lg-0">
            <div class="chart-card dashboard-transaction-card h-100">
              <div class="chart-card-header dashboard-transaction-header">
                <div>
                  <h4 class="chart-card-title">Daily Sales</h4>
                  <small class="text-muted">{{ startDate }} to {{ endDate }}</small>
                </div>
                <router-link to="/app/sales/list" class="btn btn-sm btn-outline-primary">View all</router-link>
              </div>
              <div class="dashboard-card-search-bar">
                <div class="dashboard-due-search-wrap w-100">
                  <lucide-icon name="search" class="dashboard-due-search-icon" />
                  <input
                    v-model.trim="dailySalesSearch"
                    type="text"
                    class="form-control form-control-sm dashboard-due-search-input w-100"
                    placeholder="Search sale ID, customer, salesman, amount..."
                    aria-label="Search daily sales"
                  />
                  <button
                    v-if="dailySalesSearch"
                    type="button"
                    class="dashboard-due-search-clear"
                    title="Clear search"
                    aria-label="Clear search"
                    @click="dailySalesSearch = ''"
                  >&times;</button>
                </div>
              </div>
              <div class="dashboard-transaction-table-wrap">
                <table class="table table-hover dashboard-transaction-table mb-0">
                  <thead><tr><th>Sale ID</th><th>Customer</th><th>Salesman</th><th class="text-right">Total Amount</th><th class="text-center">Details</th></tr></thead>
                  <tbody>
                    <tr v-for="sale in filteredDailySales" :key="sale.id">
                      <td class="font-weight-semibold">{{ sale.reference }}</td>
                      <td>{{ sale.customer_name }}</td>
                      <td>{{ sale.salesman }}</td>
                      <td class="text-right text-nowrap">{{ formatPriceWithSymbol(currentUser && currentUser.currency, sale.total, 2) }}</td>
                      <td class="text-center">
                        <a
                          :href="'/app/sales/detail/' + sale.id"
                          target="_blank"
                          rel="noopener noreferrer"
                          class="btn btn-sm btn-outline-primary dashboard-detail-icon"
                          title="View sale details"
                          aria-label="View sale details"
                        ><lucide-icon name="eye" /></a>
                      </td>
                    </tr>
                    <tr v-if="!filteredDailySales.length">
                      <td colspan="5" class="text-center text-muted py-4">
                        <template v-if="dailySalesSearch">No matching sales found for "{{ dailySalesSearch }}".</template>
                        <template v-else>No sales found for this period.</template>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </b-col>
          <b-col lg="6" cols="12">
            <div class="chart-card dashboard-transaction-card h-100">
              <div class="chart-card-header dashboard-transaction-header">
                <div>
                  <h4 class="chart-card-title">Daily Sale Returns</h4>
                  <small class="text-muted">{{ startDate }} to {{ endDate }}</small>
                </div>
                <router-link to="/app/sale_return/list" class="btn btn-sm btn-outline-warning">View all</router-link>
              </div>
              <div class="dashboard-transaction-table-wrap">
                <table class="table table-hover dashboard-transaction-table mb-0">
                  <thead><tr><th>Return ID</th><th>Customer</th><th>Salesman</th><th class="text-right">Total Amount</th><th class="text-center">Details</th></tr></thead>
                  <tbody>
                    <tr v-for="saleReturn in dailySaleReturns" :key="saleReturn.id">
                      <td class="font-weight-semibold">{{ saleReturn.reference }}</td>
                      <td>{{ saleReturn.customer_name }}</td>
                      <td>{{ saleReturn.salesman }}</td>
                      <td class="text-right text-nowrap">{{ formatPriceWithSymbol(currentUser && currentUser.currency, saleReturn.total, 2) }}</td>
                      <td class="text-center">
                        <a
                          :href="'/app/sale_return/detail/' + saleReturn.id"
                          target="_blank"
                          rel="noopener noreferrer"
                          class="btn btn-sm btn-outline-warning dashboard-detail-icon"
                          title="View sale return details"
                          aria-label="View sale return details"
                        ><lucide-icon name="eye" /></a>
                      </td>
                    </tr>
                    <tr v-if="!dailySaleReturns.length"><td colspan="5" class="text-center text-muted py-4">No sale returns found for this period.</td></tr>
                  </tbody>
                </table>
              </div>
            </div>
          </b-col>
        </b-row>

        <!-- Daily Purchases & Purchase Returns -->
        <b-row v-else-if="sectionId === 'daily_purchases_returns'" :key="sectionId" class="mb-3 align-items-stretch">
          <b-col lg="6" cols="12" class="mb-3 mb-lg-0">
            <div class="chart-card dashboard-transaction-card h-100">
              <div class="chart-card-header dashboard-transaction-header">
                <div>
                  <h4 class="chart-card-title">Daily Purchases</h4>
                  <small class="text-muted">{{ startDate }} to {{ endDate }}</small>
                </div>
                <router-link to="/app/purchases/list" class="btn btn-sm btn-outline-success">View all</router-link>
              </div>
              <div class="dashboard-transaction-table-wrap">
                <table class="table table-hover dashboard-transaction-table mb-0">
                  <thead><tr><th>Purchase ID</th><th>Supplier</th><th>Created By</th><th class="text-right">Total Amount</th><th class="text-center">Details</th></tr></thead>
                  <tbody>
                    <tr v-for="purchase in dailyPurchases" :key="purchase.id">
                      <td class="font-weight-semibold">{{ purchase.reference }}</td>
                      <td>{{ purchase.supplier_name }}</td>
                      <td>{{ purchase.user_name }}</td>
                      <td class="text-right text-nowrap">{{ formatPriceWithSymbol(currentUser && currentUser.currency, purchase.total, 2) }}</td>
                      <td class="text-center">
                        <a
                          :href="'/app/purchases/detail/' + purchase.id"
                          target="_blank"
                          rel="noopener noreferrer"
                          class="btn btn-sm btn-outline-success dashboard-detail-icon"
                          title="View purchase details"
                          aria-label="View purchase details"
                        ><lucide-icon name="eye" /></a>
                      </td>
                    </tr>
                    <tr v-if="!dailyPurchases.length"><td colspan="5" class="text-center text-muted py-4">No purchases found for this period.</td></tr>
                  </tbody>
                </table>
              </div>
            </div>
          </b-col>
          <b-col lg="6" cols="12">
            <div class="chart-card dashboard-transaction-card h-100">
              <div class="chart-card-header dashboard-transaction-header">
                <div>
                  <h4 class="chart-card-title">Daily Purchase Returns</h4>
                  <small class="text-muted">{{ startDate }} to {{ endDate }}</small>
                </div>
                <router-link to="/app/purchase_return/list" class="btn btn-sm btn-outline-danger">View all</router-link>
              </div>
              <div class="dashboard-transaction-table-wrap">
                <table class="table table-hover dashboard-transaction-table mb-0">
                  <thead><tr><th>Return ID</th><th>Supplier</th><th>Created By</th><th class="text-right">Total Amount</th><th class="text-center">Details</th></tr></thead>
                  <tbody>
                    <tr v-for="purchaseReturn in dailyPurchaseReturns" :key="purchaseReturn.id">
                      <td class="font-weight-semibold">{{ purchaseReturn.reference }}</td>
                      <td>{{ purchaseReturn.supplier_name }}</td>
                      <td>{{ purchaseReturn.user_name }}</td>
                      <td class="text-right text-nowrap">{{ formatPriceWithSymbol(currentUser && currentUser.currency, purchaseReturn.total, 2) }}</td>
                      <td class="text-center">
                        <a
                          :href="'/app/purchase_return/detail/' + purchaseReturn.id"
                          target="_blank"
                          rel="noopener noreferrer"
                          class="btn btn-sm btn-outline-danger dashboard-detail-icon"
                          title="View purchase return details"
                          aria-label="View purchase return details"
                        ><lucide-icon name="eye" /></a>
                      </td>
                    </tr>
                    <tr v-if="!dailyPurchaseReturns.length"><td colspan="5" class="text-center text-muted py-4">No purchase returns found for this period.</td></tr>
                  </tbody>
                </table>
              </div>
            </div>
          </b-col>
        </b-row>

        <!-- Chart: Top Selling -->
        <b-row v-else-if="sectionId === 'chart_top_selling'" :key="sectionId" class="mb-3 align-items-stretch">
          <b-col cols="12">
            <div class="chart-card h-100">
              <div class="chart-card-header">
                <h4 class="chart-card-title">{{ $t('Top_Selling_Products') }} ({{ new Date().getFullYear() }})</h4>
              </div>
              <div class="chart-card-body">
                <apexchart v-if="!loading" type="donut" :height="chartHeight" :options="chartProductOptions" :series="chartProductSeries"></apexchart>
                <div v-else class="text-center py-5"><div class="spinner spinner-primary"></div></div>
              </div>
            </div>
          </b-col>
        </b-row>

        <!-- Sales by Payment + Stock Value -->
        <b-row v-else-if="sectionId === 'sales_by_payment_stock_value'" :key="sectionId" class="mb-3 align-items-stretch">
          <b-col md="6" class="mb-3 mb-md-0">
            <div class="info-card h-100">
              <div class="info-card-header">
                <h4 class="info-card-title">{{ $t('Sales_by_Payment') || 'Sales by Payment' }}</h4>
                <div class="info-card-menu"><lucide-icon name="more-vertical" /></div>
              </div>
              <div class="info-card-body">
                <div v-for="(payment, index) in sales_by_payment" :key="index" class="info-card-item">
                  <div class="info-card-item-header">
                    <div class="info-card-item-label">
                      <span class="info-card-dot" :class="'dot-' + payment.color"></span>
                      <span>{{ payment.name }}</span>
                    </div>
                    <div class="info-card-item-value">
                      {{ formatPriceWithSymbol(currentUser && currentUser.currency, payment.amount || 0, 2) }}
                      <span class="info-card-percentage">({{ payment.percentage }}%)</span>
                    </div>
                  </div>
                  <div class="info-card-progress">
                    <div class="info-card-progress-bar" :class="'progress-' + payment.color" :style="{ width: payment.percentage + '%' }"></div>
                  </div>
                </div>
              </div>
            </div>
          </b-col>
          <b-col md="6" class="mb-3 mb-md-0">
            <div class="info-card h-100">
              <div class="info-card-header">
                <h4 class="info-card-title">{{ $t('Stock_Value') || 'Stock Value' }}</h4>
                <div class="info-card-menu"><lucide-icon name="more-vertical" /></div>
              </div>
              <div class="info-card-body">
                <div class="info-card-item stock-value-item">
                  <div class="info-card-item-header">
                    <div class="info-card-item-label">
                      <div class="info-card-icon stock-icon-cost"><lucide-icon name="dollar-sign" /></div>
                      <span>{{ $t('Stock_Value_by_Cost') || 'Stock Value by Cost' }}</span>
                    </div>
                    <div class="info-card-item-value">{{ formatPriceWithSymbol(currentUser && currentUser.currency, stock_value.by_cost || 0, 2) }}</div>
                  </div>
                </div>
                <div class="info-card-item stock-value-item">
                  <div class="info-card-item-header">
                    <div class="info-card-item-label">
                      <div class="info-card-icon stock-icon-retail"><lucide-icon name="tag" /></div>
                      <span>{{ $t('Stock_Value_by_Retail') || 'Stock Value by Retail' }}</span>
                    </div>
                    <div class="info-card-item-value">{{ formatPriceWithSymbol(currentUser && currentUser.currency, stock_value.by_retail || 0, 2) }}</div>
                  </div>
                </div>
                <div class="info-card-item stock-value-item">
                  <div class="info-card-item-header">
                    <div class="info-card-item-label">
                      <div class="info-card-icon stock-icon-wholesale"><lucide-icon name="package" /></div>
                      <span>{{ $t('Stock_Value_by_Wholesale') || 'Stock Value by Wholesale' }}</span>
                    </div>
                    <div class="info-card-item-value">{{ formatPriceWithSymbol(currentUser && currentUser.currency, stock_value.by_wholesale || 0, 2) }}</div>
                  </div>
                </div>
              </div>
            </div>
          </b-col>
        </b-row>

        <!-- Chart: Payment Sent/Received -->
        <b-row v-else-if="sectionId === 'chart_payment_sent_received'" :key="sectionId" class="mb-3 align-items-stretch">
          <b-col cols="12">
            <div class="chart-card h-100">
              <div class="chart-card-header">
                <h4 class="chart-card-title">{{ $t('Payment_Sent_Received') }}</h4>
              </div>
              <div class="chart-card-body">
                <apexchart v-if="!loading" type="area" :height="chartHeight" :options="chartPaymentOptions" :series="chartPaymentSeries"></apexchart>
                <div v-else class="text-center py-5"><div class="spinner spinner-primary"></div></div>
              </div>
            </div>
          </b-col>
        </b-row>

        <!-- Chart: Top Customers -->
        <b-row v-else-if="sectionId === 'chart_top_customers'" :key="sectionId" class="mb-3 align-items-stretch">
          <b-col cols="12">
            <div class="chart-card h-100">
              <div class="chart-card-header">
                <h4 class="chart-card-title">{{ $t('TopCustomers') }} ({{ CurrentMonth }})</h4>
              </div>
              <div class="chart-card-body">
                <apexchart v-if="!loading" type="pie" :height="chartHeight" :options="chartCustomerOptions" :series="chartCustomerSeries"></apexchart>
                <div v-else class="text-center py-5"><div class="spinner spinner-primary"></div></div>
              </div>
            </div>
          </b-col>
        </b-row>

        <!-- Table: Stock Alert -->
        <b-row v-else-if="sectionId === 'table_stock_alert'" :key="sectionId" class="mb-3 align-items-stretch">
          <b-col cols="12">
            <div class="table-card h-100">
              <div class="table-card-header">
                <h4 class="table-card-title">{{ $t('StockAlert') }}</h4>
                <router-link to="/app/products/list" class="table-card-link">{{ $t('View') }} {{ $t('All') }} <lucide-icon name="arrow-right" /></router-link>
              </div>
              <div class="table-card-body">
                <vue-good-table
                  :columns="columns_stock"
                  row-style-class="text-left"
                  :rows="stock_alerts"
                  :pagination-options="{ enabled: false }"
                >
                  <template slot="table-row" slot-scope="props">
                    <div v-if="props.column.field == 'stock_alert'">
                      <span class="stock-alert-badge">{{ props.row.stock_alert }}</span>
                    </div>
                  </template>
                </vue-good-table>
              </div>
            </div>
          </b-col>
        </b-row>

        <!-- Table: Top Selling Products -->
        <b-row v-else-if="sectionId === 'table_top_selling_products'" :key="sectionId" class="mb-3 align-items-stretch">
          <b-col cols="12">
            <div class="table-card h-100">
              <div class="table-card-header">
                <h4 class="table-card-title">{{ $t('Top_Selling_Products') }} ({{ CurrentMonth }})</h4>
              </div>
              <div class="table-card-body">
                <vue-good-table
                  :columns="columns_products"
                  row-style-class="text-left"
                  :rows="products"
                  :pagination-options="{ enabled: false }"
                >
                  <template slot="table-row" slot-scope="props">
                    <div v-if="props.column.field == 'total'">
                      <span class="font-weight-bold text-success">{{ formatPriceWithSymbol(currentUser && currentUser.currency, props.row.total, 2) }}</span>
                    </div>
                  </template>
                </vue-good-table>
              </div>
            </div>
          </b-col>
        </b-row>

        <!-- Table: Pending Sale Orders (Shipment Not Done) -->
        <b-row v-else-if="sectionId === 'table_pending_sale_orders'" :key="sectionId" class="mb-3">
          <b-col cols="12">
            <div class="table-card">
              <div class="table-card-header d-flex flex-wrap align-items-center justify-content-between" style="gap: 10px;">
                <div class="d-flex align-items-center" style="gap: 8px;">
                  <h4 class="table-card-title mb-0">
                    Pending Sale Orders (Shipment Not Done)
                  </h4>
                  <span class="badge badge-warning" style="font-size: 0.78rem;">
                    {{ pendingOrdersMeta.total }} pending
                  </span>
                </div>
                <router-link to="/app/sales/list" class="table-card-link">
                  {{ $t('View') }} {{ $t('All') }} <lucide-icon name="arrow-right" />
                </router-link>
              </div>

              <div class="table-card-body">
                <!-- Search & Filter Bar Above Table -->
                <div class="d-flex flex-wrap align-items-center justify-content-between mb-3" style="gap: 10px;">
                  <div class="d-flex flex-wrap align-items-center" style="gap: 8px; flex: 1 1 380px;">
                    <b-form-select
                      v-model="pendingOrdersSearchBy"
                      size="sm"
                      :options="[
                        { value: 'all', text: 'Search: All' },
                        { value: 'product', text: 'Product Wise' },
                        { value: 'customer', text: 'Customer Wise (Name / Phone)' }
                      ]"
                      style="max-width: 220px;"
                      @change="fetchPendingSaleOrders(1)"
                    />
                    <b-form-input
                      v-model="pendingOrdersSearch"
                      size="sm"
                      :placeholder="pendingOrdersSearchPlaceholder"
                      style="max-width: 320px;"
                      @input="onPendingOrdersSearchInput"
                    />
                    <b-button
                      v-if="pendingOrdersSearch"
                      size="sm"
                      variant="outline-secondary"
                      @click="pendingOrdersSearch = ''; fetchPendingSaleOrders(1)"
                    >
                      Clear
                    </b-button>
                  </div>

                  <div class="d-flex align-items-center" style="gap: 8px;">
                    <span class="small text-muted">Show:</span>
                    <b-form-select
                      v-model="pendingOrdersPerPage"
                      size="sm"
                      :options="[
                        { value: 10, text: '10' },
                        { value: 20, text: '20' },
                        { value: 50, text: '50' }
                      ]"
                      style="width: 78px;"
                      @change="fetchPendingSaleOrders(1)"
                    />
                  </div>
                </div>

                <div v-if="pendingOrdersLoading" class="text-center py-4 text-muted">
                  <div class="spinner spinner-primary mr-2"></div>
                  Loading pending sale orders...
                </div>

                <div v-else class="table-responsive">
                  <table class="table table-hover table-bordered table-sm mb-0 align-middle">
                    <thead style="background: #f8f9fc; color: #1f2937;">
                      <tr>
                        <th>Order Ref &amp; Date</th>
                        <th>Customer (Name &amp; Phone)</th>
                        <th>Products</th>
                        <th>Branch</th>
                        <th class="text-right">Total</th>
                        <th class="text-right">Paid / Due</th>
                        <th>Shipment</th>
                        <th class="text-center" style="width: 80px;">Action</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr v-if="!pendingSaleOrders.length">
                        <td colspan="8" class="text-center text-muted py-4">
                          No unshipped sale orders found.
                        </td>
                      </tr>
                      <tr v-for="ord in pendingSaleOrders" :key="ord.id">
                        <td class="text-nowrap">
                          <router-link :to="`/app/sales/detail/${ord.id}`" class="font-weight-bold text-primary">
                            {{ ord.Ref }}
                          </router-link>
                          <div class="small text-muted">{{ ord.date }}</div>
                        </td>
                        <td>
                          <div class="font-weight-bold text-dark">{{ ord.customer_name }}</div>
                          <div class="small text-muted" v-if="ord.customer_phone">{{ ord.customer_phone }}</div>
                        </td>
                        <td style="max-width: 300px;">
                          <div
                            v-for="(p, idx) in (ord.products || []).slice(0, 3)"
                            :key="idx"
                            class="small"
                            style="line-height: 1.35;"
                          >
                            <span class="font-weight-bold text-dark">{{ p.name }}</span>
                            <span class="text-muted"> &times; {{ p.qty }}</span>
                          </div>
                          <div v-if="ord.products && ord.products.length > 3" class="small text-primary font-weight-bold">
                            +{{ ord.products.length - 3 }} more item(s)
                          </div>
                        </td>
                        <td class="small">{{ ord.warehouse_name }}</td>
                        <td class="text-right text-nowrap font-weight-bold">
                          {{ formatPriceWithSymbol(currentUser && currentUser.currency, ord.GrandTotal, 2) }}
                        </td>
                        <td class="text-right text-nowrap small">
                          <div class="text-success">Paid: {{ formatPriceWithSymbol(currentUser && currentUser.currency, ord.paid_amount, 2) }}</div>
                          <div :class="ord.due > 0 ? 'text-danger font-weight-bold' : 'text-muted'">
                            Due: {{ formatPriceWithSymbol(currentUser && currentUser.currency, ord.due, 2) }}
                          </div>
                        </td>
                        <td class="text-nowrap">
                          <span class="badge badge-warning" style="font-size: 0.72rem;">
                            {{ ord.shipping_status === 'ordered' ? 'Ordered (Unshipped)' : 'Pending Shipment' }}
                          </span>
                        </td>
                        <td class="text-center text-nowrap">
                          <router-link
                            :to="`/app/sales/detail/${ord.id}`"
                            class="btn btn-sm btn-outline-primary"
                            style="font-size: 0.74rem; padding: 2px 8px;"
                          >
                            View
                          </router-link>
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>

                <!-- Centered Pagination -->
                <div class="d-flex flex-wrap align-items-center justify-content-between mt-3" style="gap: 10px;">
                  <div class="small text-muted">
                    Page {{ pendingOrdersMeta.current_page }} of {{ pendingOrdersMeta.last_page }}
                    ({{ pendingOrdersMeta.total }} unshipped order(s))
                  </div>
                  <div class="mx-auto">
                    <b-pagination
                      v-if="pendingOrdersMeta.total > pendingOrdersMeta.per_page"
                      v-model="pendingOrdersMeta.current_page"
                      :total-rows="pendingOrdersMeta.total"
                      :per-page="pendingOrdersMeta.per_page"
                      size="sm"
                      class="mb-0"
                      @change="p => fetchPendingSaleOrders(p)"
                    />
                  </div>
                  <div style="min-width: 120px;"></div>
                </div>
              </div>
            </div>
          </b-col>
        </b-row>

        <!-- Table: Further Discount Reminders (Permission-Gated) -->
        <b-row
          v-else-if="sectionId === 'table_further_discount_reminders' && canViewFurtherDiscountReminders"
          :key="sectionId"
          class="mb-3"
        >
          <b-col cols="12">
            <div class="table-card">
              <div class="table-card-header d-flex flex-wrap align-items-center justify-content-between" style="gap: 10px;">
                <div class="d-flex flex-wrap align-items-center" style="gap: 8px;">
                  <h4 class="table-card-title mb-0">
                    Further Discount Reminders
                  </h4>
                  <span class="badge badge-primary" style="font-size: 0.78rem;">
                    {{ discountRemindersSummary.total_reminders }} active
                  </span>
                  <span v-if="discountRemindersSummary.total_receivable_amount > 0" class="badge badge-success" style="font-size: 0.78rem;">
                    Receivable: {{ currentUser.currency }} {{ formatNumber(discountRemindersSummary.total_receivable_amount, 2) }}
                  </span>
                </div>
                <a
                  href="/app/purchases/further-discount-reminders"
                  target="_blank"
                  rel="noopener noreferrer"
                  class="table-card-link"
                >
                  View More Details <lucide-icon name="external-link" :size="14" />
                </a>
              </div>

              <div class="table-card-body">
                <!-- Search & Filter Bar Above Table -->
                <div class="d-flex flex-wrap align-items-center justify-content-between mb-3" style="gap: 10px;">
                  <div class="d-flex flex-wrap align-items-center" style="gap: 8px; flex: 1 1 380px;">
                    <b-form-select
                      v-model="discountRemindersType"
                      size="sm"
                      :options="[
                        { value: 'all', text: 'All Types' },
                        { value: 'qty', text: 'Qty / Annual Targets' },
                        { value: 'days', text: 'Early Payment Days' }
                      ]"
                      style="max-width: 190px;"
                      @change="fetchFurtherDiscountReminders(1)"
                    />
                    <b-form-input
                      v-model.trim="discountRemindersSearch"
                      size="sm"
                      placeholder="Search model, code, alt code, purchase #, supplier..."
                      style="max-width: 340px;"
                      @input="onDiscountRemindersSearchInput"
                    />
                    <b-button
                      v-if="discountRemindersSearch"
                      size="sm"
                      variant="outline-secondary"
                      @click="discountRemindersSearch = ''; fetchFurtherDiscountReminders(1)"
                    >
                      Clear
                    </b-button>
                  </div>

                  <div class="d-flex align-items-center" style="gap: 8px;">
                    <span class="small text-muted">Show:</span>
                    <b-form-select
                      v-model.number="discountRemindersPerPage"
                      size="sm"
                      :options="[
                        { value: 10, text: '10' },
                        { value: 20, text: '20' },
                        { value: 30, text: '30' }
                      ]"
                      style="width: 78px;"
                      @change="fetchFurtherDiscountReminders(1)"
                    />
                  </div>
                </div>

                <div v-if="discountRemindersLoading" class="text-center py-4 text-muted">
                  <div class="spinner spinner-primary mr-2"></div>
                  Loading further discount reminders...
                </div>

                <div v-else class="table-responsive">
                  <table class="table table-hover table-bordered table-sm mb-0 align-middle">
                    <thead style="background: #f8f9fc; color: #1f2937;">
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
                      </tr>
                    </thead>
                    <tbody>
                      <tr v-if="!furtherDiscountReminders.length">
                        <td colspan="9" class="text-center text-muted py-4">
                          No further discount reminders found.
                        </td>
                      </tr>
                      <tr v-for="item in furtherDiscountReminders" :key="item.key">
                        <td class="align-middle">
                          <a
                            :href="'/app/purchases/detail/' + item.purchase_id"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="font-weight-bold text-primary"
                          >
                            {{ item.purchase_ref }}
                          </a>
                          <div class="small text-muted">{{ item.purchase_date }}</div>
                          <div class="small font-weight-bold text-dark">{{ item.supplier_name }}</div>
                        </td>
                        <td class="align-middle font-weight-bold text-dark">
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
                        <td class="align-middle" style="min-width: 155px;">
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
                            <span v-else class="small text-muted">No qty target</span>
                          </template>
                          <template v-else>
                            <div v-if="item.status === 'achieved'" class="small font-weight-bold text-success">Paid</div>
                            <div v-else-if="item.days_remaining !== null && item.days_remaining >= 0" class="small font-weight-bold" :class="item.days_remaining <= 3 ? 'text-danger' : 'text-warning'">
                              {{ item.days_remaining }} day(s) left
                            </div>
                            <div v-else-if="item.days_remaining !== null" class="small font-weight-bold text-danger">
                              Missed ({{ Math.abs(item.days_remaining) }}d)
                            </div>
                            <span v-else class="small text-muted">—</span>
                          </template>
                        </td>
                        <td class="align-middle text-right font-weight-bold text-primary" style="white-space: nowrap;">
                          {{ currentUser.currency }} {{ formatNumber(item.discount_amount, 2) }}
                        </td>
                        <td class="align-middle text-center">
                          <span class="badge px-2 py-1" :class="discountReminderBadgeClass(item.status)">
                            {{ item.status_label }}
                          </span>
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>

                <!-- Pagination -->
                <div
                  v-if="discountRemindersMeta.total > 0"
                  class="d-flex flex-wrap align-items-center justify-content-between mt-3"
                  style="gap: 10px;"
                >
                  <div class="small text-muted">
                    Showing {{ furtherDiscountReminders.length }} of {{ discountRemindersMeta.total }} reminder(s)
                  </div>
                  <div class="d-flex justify-content-center flex-grow-1">
                    <b-pagination
                      v-if="discountRemindersMeta.total > discountRemindersMeta.per_page"
                      v-model="discountRemindersMeta.current_page"
                      :total-rows="discountRemindersMeta.total"
                      :per-page="discountRemindersMeta.per_page"
                      size="sm"
                      class="mb-0"
                      @change="p => fetchFurtherDiscountReminders(p)"
                    />
                  </div>
                  <div style="min-width: 120px;"></div>
                </div>
              </div>
            </div>
          </b-col>
        </b-row>

        <!-- Table: Recent Sales -->
        <b-row v-else-if="sectionId === 'table_recent_sales'" :key="sectionId" class="mb-3">
          <b-col cols="12">
            <div class="table-card">
              <div class="table-card-header">
                <h4 class="table-card-title">{{ $t('Recent_Sales') }}</h4>
                <router-link to="/app/sales/list" class="table-card-link">{{ $t('View') }} {{ $t('All') }} <lucide-icon name="arrow-right" /></router-link>
              </div>
              <div class="table-card-body">
                <vue-good-table
                  v-if="!loading"
                  :columns="columns_sales"
                  row-style-class="text-left"
                  :rows="sales"
                  :pagination-options="{ enabled: false }"
                >
                  <template slot="table-row" slot-scope="props">
                    <div v-if="props.column.field == 'statut'">
                      <span v-if="props.row.statut == 'completed'" class="badge badge-success">{{ $t('complete') }}</span>
                      <span v-else-if="props.row.statut == 'pending'" class="badge badge-info">{{ $t('Pending') }}</span>
                      <span v-else class="badge badge-warning">{{ $t('Ordered') }}</span>
                    </div>
                    <div v-else-if="props.column.field == 'payment_status'">
                      <span v-if="props.row.payment_status == 'paid'" class="badge badge-success">{{ $t('Paid') }}</span>
                      <span v-else-if="props.row.payment_status == 'partial'" class="badge badge-primary">{{ $t('partial') }}</span>
                      <span v-else class="badge badge-warning">{{ $t('Unpaid') }}</span>
                    </div>
                    <span v-else-if="props.column.field == 'GrandTotal'">{{ formatPriceWithSymbol(currentUser && currentUser.currency, props.row.GrandTotal, 2) }}</span>
                    <span v-else-if="props.column.field == 'paid_amount'">{{ formatPriceWithSymbol(currentUser && currentUser.currency, props.row.paid_amount, 2) }}</span>
                    <span v-else-if="props.column.field == 'due'">{{ formatPriceWithSymbol(currentUser && currentUser.currency, props.row.due, 2) }}</span>
                  </template>
                </vue-good-table>
              </div>
            </div>
          </b-col>
        </b-row>

        <!-- Table: Customer Due Balance (filtered by dashboard date range) -->
        <b-row v-else-if="sectionId === 'table_today_due_customers'" :key="sectionId" class="mb-3">
          <b-col cols="12">
            <div class="table-card">
              <div class="table-card-header flex-wrap" style="gap: 0.75rem;">
                <div>
                  <h4 class="table-card-title">
                    {{ periodMode === 'daily' ? "Today's Due Customers" : ("Customer Due Balance · " + summaryPeriodLabel) }}
                  </h4>
                  <small class="text-muted">Due Date: {{ todayDueDate }}</small>
                </div>
                <div class="d-flex align-items-center flex-wrap" style="gap: 0.75rem;">
                  <div class="dashboard-due-search-wrap">
                    <lucide-icon name="search" class="dashboard-due-search-icon" />
                    <input
                      v-model.trim="todayDueSearch"
                      type="text"
                      class="form-control form-control-sm dashboard-due-search-input"
                      placeholder="Search customer, code, phone, invoice..."
                      aria-label="Search due customers"
                    />
                    <button
                      v-if="todayDueSearch"
                      type="button"
                      class="dashboard-due-search-clear"
                      title="Clear search"
                      aria-label="Clear search"
                      @click="todayDueSearch = ''"
                    >&times;</button>
                  </div>
                  <span v-if="filteredTodayDueCustomers.length" class="badge badge-warning px-2 py-1">
                    {{ filteredTodayDueCustomers.length }} {{ filteredTodayDueCustomers.length === 1 ? 'Customer' : 'Customers' }} ·
                    Due: {{ formatPriceWithSymbol(currentUser && currentUser.currency, todayDueCustomersTotal, 2) }}
                  </span>
                  <router-link
                    :to="periodMode === 'daily' ? '/app/sales/list?credit_status=due_today' : '/app/sales/list'"
                    class="table-card-link"
                  >
                    {{ $t('View') }} {{ $t('All') }} <lucide-icon name="arrow-right" />
                  </router-link>
                </div>
              </div>
              <div class="dashboard-transaction-table-wrap">
                <table class="table table-hover dashboard-transaction-table mb-0">
                  <thead>
                    <tr>
                      <th>Customer</th>
                      <th>Phone</th>
                      <th>Invoices Due</th>
                      <th>Due Date</th>
                      <th class="text-right">Invoice Total</th>
                      <th class="text-right">Paid</th>
                      <th class="text-right">Due Balance</th>
                      <th class="text-center">Details</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="customer in filteredTodayDueCustomers" :key="customer.client_id">
                      <td>
                        <div class="font-weight-semibold">{{ customer.customer_name }}</div>
                        <small v-if="customer.code" class="text-muted">{{ customer.code }}</small>
                      </td>
                      <td class="text-nowrap">{{ customer.phone }}</td>
                      <td>
                        <div class="d-flex flex-wrap" style="gap: 0.35rem;">
                          <a
                            v-for="inv in customer.invoices"
                            :key="inv.id"
                            :href="'/app/sales/detail/' + inv.id"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="badge badge-outline-primary text-decoration-none"
                            :title="'View invoice ' + inv.reference + (inv.due_date ? ' (Due: ' + inv.due_date + ')' : '')"
                          >{{ inv.reference }}</a>
                        </div>
                      </td>
                      <td class="text-nowrap">
                        <div class="d-flex flex-wrap" style="gap: 0.25rem;">
                          <span
                            v-for="d in (customer.due_dates && customer.due_dates.length ? customer.due_dates : [customer.due_date])"
                            :key="d"
                            class="badge badge-outline-warning"
                          >{{ d }}</span>
                        </div>
                      </td>
                      <td class="text-right text-nowrap">{{ formatPriceWithSymbol(currentUser && currentUser.currency, customer.invoice_total, 2) }}</td>
                      <td class="text-right text-nowrap">{{ formatPriceWithSymbol(currentUser && currentUser.currency, customer.paid_amount, 2) }}</td>
                      <td class="text-right text-nowrap font-weight-bold text-danger">
                        {{ formatPriceWithSymbol(currentUser && currentUser.currency, customer.due_balance, 2) }}
                      </td>
                      <td class="text-center">
                        <a
                          :href="'/app/People/customers/' + customer.client_id + '/details'"
                          target="_blank"
                          rel="noopener noreferrer"
                          class="btn btn-sm btn-outline-primary dashboard-detail-icon"
                          title="View customer details"
                          aria-label="View customer details"
                        ><lucide-icon name="eye" /></a>
                      </td>
                    </tr>
                    <tr v-if="!filteredTodayDueCustomers.length">
                      <td colspan="8" class="text-center text-muted py-4">
                        <template v-if="todayDueSearch">No matching customers found for "{{ todayDueSearch }}".</template>
                        <template v-else>{{ periodMode === 'daily' ? 'No customers with a due balance today.' : 'No customers with a due balance for this period.' }}</template>
                      </td>
                    </tr>
                  </tbody>
                  <tfoot v-if="filteredTodayDueCustomers.length">
                    <tr class="font-weight-bold bg-light">
                      <td colspan="4">Total ({{ filteredTodayDueCustomers.length }} {{ filteredTodayDueCustomers.length === 1 ? 'Customer' : 'Customers' }})</td>
                      <td class="text-right text-nowrap">{{ formatPriceWithSymbol(currentUser && currentUser.currency, todayDueCustomersInvoiceTotal, 2) }}</td>
                      <td class="text-right text-nowrap">{{ formatPriceWithSymbol(currentUser && currentUser.currency, todayDueCustomersPaidTotal, 2) }}</td>
                      <td class="text-right text-nowrap text-danger">{{ formatPriceWithSymbol(currentUser && currentUser.currency, todayDueCustomersTotal, 2) }}</td>
                      <td></td>
                    </tr>
                  </tfoot>
                </table>
              </div>
            </div>
          </b-col>
        </b-row>
      </template>

      <!-- Mobile: bottom tab bar (fixed; desktop hidden via CSS) -->
      <nav class="dashboard-mobile-only mobile-tabbar" role="navigation" :aria-label="$t('dashboard') || 'Dashboard'">
        <router-link
          v-for="tab in mobileTabBarItemsFiltered"
          :key="tab.key"
          :to="tab.to"
          :exact="tab.exact"
          class="mobile-tabbar__item ripple-touch"
          active-class="mobile-tabbar__item--active"
        >
          <lucide-icon :name="tab.iconName" />
          <span class="mobile-tabbar__label">{{ tab.label }}</span>
        </router-link>
      </nav>
    </div>

    <div v-else>
      <div class="welcome-card">
        <div class="welcome-icon">
          <lucide-icon name="home" />
        </div>
        <h3>{{ $t('Welcome_to_your_Dashboard') }}</h3>
        <p class="text-muted">{{ $t('No_dashboard_permission') }}</p>
      </div>
    </div>
  </div>
</template>

<script>
import { mapGetters } from "vuex";
import VueApexCharts from "vue-apexcharts";
import DateRangePicker from "vue2-daterange-picker";
import "vue2-daterange-picker/dist/vue2-daterange-picker.css";
import moment from "moment";
import {
  formatPriceDisplay as formatPriceDisplayHelper,
  getPriceFormatSetting
} from "../../../utils/priceFormat";

export default {
  components: {
    apexchart: VueApexCharts,
    "date-range-picker": DateRangePicker,
  },
  metaInfo: { title: "Dashboard" },
  data() {
    // Initial range (will be overwritten from setting in mounted)
    const end = moment().endOf("day");
    const start = end.clone().startOf("day");
    return {
      dateRange: { startDate: start.toDate(), endDate: end.toDate() },
      startDate: start.format("YYYY-MM-DD"),
      endDate: end.format("YYYY-MM-DD"),
      defaultDateRange: "today",
      periodMode: "daily",
      locale: {
        Label: this.$t("Apply") || "Apply",
        cancelLabel: this.$t("Cancel") || "Cancel",
        weekLabel: "W",
        customRangeLabel: this.$t("CustomRange") || "Custom Range",
        daysOfWeek: moment.weekdaysMin(),
        monthNames: moment.monthsShort(),
        firstDay: 1
      },
      today_mode: true,

      sales: [],
      dailySales: [],
      dailySalesSearch: "",
      dailySaleReturns: [],
      dailyPurchases: [],
      dailyPurchaseReturns: [],
      todayDueDate: moment().format("YYYY-MM-DD"),
      todayDueCustomers: [],
      todayDueSearch: "",
      pendingSaleOrders: [],
      pendingOrdersLoading: false,
      pendingOrdersSearch: "",
      pendingOrdersSearchBy: "all",
      pendingOrdersPerPage: 10,
      pendingOrdersSearchTimer: null,
      pendingOrdersMeta: {
        current_page: 1,
        last_page: 1,
        per_page: 10,
        total: 0
      },
      furtherDiscountReminders: [],
      discountRemindersLoading: false,
      discountRemindersSearch: "",
      discountRemindersType: "all",
      discountRemindersPerPage: 10,
      discountRemindersSearchTimer: null,
      discountRemindersSummary: {
        total_reminders: 0,
        total_receivable_amount: 0,
        achieved_count: 0,
        urgent_count: 0,
        qty_targets_count: 0,
        early_payment_count: 0
      },
      discountRemindersMeta: {
        current_page: 1,
        last_page: 1,
        per_page: 10,
        total: 0
      },
      supplierAging: {
        as_of: moment().format("YYYY-MM-DD"),
        range_label: moment().format("YYYY-MM-DD"),
        summary: {
          due_today_amount: 0,
          due_today_invoices: 0,
          due_today_suppliers: 0,
          due_in_range_amount: 0,
          due_in_range_invoices: 0,
          overdue_amount: 0,
          overdue_invoices: 0,
          overdue_suppliers: 0,
          payable_now_amount: 0,
          payable_now_invoices: 0,
          payable_now_suppliers: 0,
          upcoming_7d_amount: 0,
          upcoming_7d_invoices: 0,
          total_outstanding: 0,
          total_invoices: 0,
          total_suppliers: 0
        },
        suppliers: []
      },
      supplierAgingFilter: "payable_now",
      supplierAgingSearch: "",
      expandedSupplierIds: [],
      warehouses: [],
      warehouse_id: null,
      stock_alerts: [],
      report_today: {
        revenue: 0,
        today_purchases: 0,
        today_sales: 0,
        return_sales: 0,
        return_purchases: 0,
        // new summary metrics
        sales_due: 0,
        purchase_due: 0,
        today_invoices: 0,
        today_profit: 0
      },
      products: [],
      CurrentMonth: "",
      loading: true,
      // Optional price format key for frontend display (loaded from system settings/Vuex store)
      price_format_key: null,

      // Dashboard widget order (from System Settings); array of section ids
      dashboardSectionOrder: [],

      // Dashboard font (from System Settings)
      dashboardFontSize: "",
      dashboardFontFamily: "",

      // Sales by Payment data
      sales_by_payment: [
        { name: 'Cash', amount: 0, percentage: 0, color: 'orange' },
        { name: 'Card', amount: 0, percentage: 0, color: 'blue' },
        { name: 'Bank Transfer', amount: 0, percentage: 0, color: 'green' },
        { name: 'Cheque', amount: 0, percentage: 0, color: 'grey' }
      ],

      // Stock Value data
      stock_value: {
        by_cost: 0,
        by_retail: 0,
        by_wholesale: 0
      },

      // ApexCharts data
      chartSalesSeries: [],
      chartProductSeries: [],
      chartCustomerSeries: [],
      chartPaymentSeries: [],

      // ApexCharts options
      chartSalesOptions: {},
      chartProductOptions: {},
      chartCustomerOptions: {},
      chartPaymentOptions: {}
    };
  },
  computed: {
    ...mapGetters(["currentUserPermissions", "currentUser"]),

    warehouseOptions() {
      return (this.warehouses || []).map(w => ({
        label: w.name,
        value: Number(w.id)
      }));
    },

    columns_sales() {
      return [
        { label: this.$t("Reference"), field: "Ref", tdClass: "text-left", thClass: "text-left", sortable: false },
        { label: this.$t("Customer"), field: "client_name", tdClass: "text-left", thClass: "text-left", sortable: false },
        { label: this.$t("warehouse"), field: "warehouse_name", tdClass: "text-left", thClass: "text-left", sortable: false },
        { label: this.$t("Status"), field: "statut", tdClass: "text-left", thClass: "text-left", sortable: false },
        { label: this.$t("Total"), field: "GrandTotal", tdClass: "text-left", thClass: "text-left", sortable: false },
        { label: this.$t("Paid"), field: "paid_amount", tdClass: "text-left", thClass: "text-left", sortable: false },
        { label: this.$t("Due"), field: "due", tdClass: "text-left", thClass: "text-left", sortable: false },
        { label: this.$t("PaymentStatus"), field: "payment_status", sortable: false, tdClass: "text-left", thClass: "text-left" }
      ];
    },
    columns_stock() {
      return [
        { label: this.$t("ProductCode"), field: "code", tdClass: "text-left", thClass: "text-left", sortable: false },
        { label: this.$t("ProductName"), field: "name", tdClass: "text-left", thClass: "text-left", sortable: false },
        { label: this.$t("warehouse"), field: "warehouse", tdClass: "text-left", thClass: "text-left", sortable: false },
        { label: this.$t("Quantity"), field: "quantity", tdClass: "text-left", thClass: "text-left", sortable: false },
        { label: this.$t("AlertQuantity"), field: "stock_alert", tdClass: "text-left", thClass: "text-left", sortable: false }
      ];
    },
    columns_products() {
      return [
        { label: this.$t("ProductName"), field: "name", tdClass: "text-left", thClass: "text-left", sortable: false },
        { label: this.$t("TotalSales"), field: "total_sales", tdClass: "text-left", thClass: "text-left", sortable: false },
        { label: this.$t("TotalAmount"), field: "total", tdClass: "text-left", thClass: "text-left", sortable: false }
      ];
    },

    // Default section ids (must match System Settings > Dashboard tab)
    defaultDashboardSectionIds() {
      return [
        "header",
        "stat_cards_1",
        "stat_cards_2",
        "table_pending_sale_orders",
        "table_further_discount_reminders",
        "table_supplier_aging",
        "chart_sales_purchases",
        "daily_purchases_returns",
        "chart_top_selling",
        "sales_by_payment_stock_value",
        "chart_payment_sent_received",
        "chart_top_customers",
        "table_stock_alert",
        "table_top_selling_products",
        "table_recent_sales",
        "table_today_due_customers"
      ];
    },

    pendingOrdersSearchPlaceholder() {
      if (this.pendingOrdersSearchBy === "product") {
        return "Search by product model, alt model, or code...";
      }
      if (this.pendingOrdersSearchBy === "customer") {
        return "Search by customer name or phone number...";
      }
      return "Search by product, customer name, phone, or order ref...";
    },

    filteredSupplierAgingRows() {
      const list = Array.isArray(this.supplierAging && this.supplierAging.suppliers)
        ? this.supplierAging.suppliers
        : [];
      const mode = this.supplierAgingFilter || "payable_now";
      const q = (this.supplierAgingSearch || "").trim().toLowerCase();

      return list
        .map(supplier => {
          const allInvoices = Array.isArray(supplier.invoices) ? supplier.invoices : [];
          let visibleInvoices = allInvoices;
          if (mode === "due_today") {
            visibleInvoices = allInvoices.filter(inv => inv.is_due_today);
          } else if (mode === "overdue") {
            visibleInvoices = allInvoices.filter(inv => inv.is_overdue);
          } else if (mode === "payable_now") {
            visibleInvoices = allInvoices.filter(inv => inv.is_due_today || inv.is_overdue);
          } else if (mode === "upcoming_7d") {
            visibleInvoices = allInvoices.filter(inv => inv.is_upcoming_7d);
          }

          if (!visibleInvoices.length) {
            return null;
          }

          if (q) {
            const nameMatch = String(supplier.supplier_name || "").toLowerCase().includes(q);
            const phoneMatch = String(supplier.supplier_phone || "").toLowerCase().includes(q);
            const branchMatch = String(supplier.branches || "").toLowerCase().includes(q);
            const matchingInvoices = visibleInvoices.filter(inv =>
              String(inv.reference || "").toLowerCase().includes(q) ||
              String(inv.invoice_no || "").toLowerCase().includes(q) ||
              String(inv.warehouse_name || "").toLowerCase().includes(q) ||
              String(inv.due_date || "").toLowerCase().includes(q) ||
              String(inv.status_label || "").toLowerCase().includes(q)
            );
            if (!nameMatch && !phoneMatch && !branchMatch && !matchingInvoices.length) {
              return null;
            }
            if (!nameMatch && !phoneMatch && matchingInvoices.length) {
              visibleInvoices = matchingInvoices;
            }
          }

          const visibleTotal = visibleInvoices.reduce((sum, inv) => sum + (Number(inv.outstanding) || 0), 0);
          return {
            ...supplier,
            visible_invoices: visibleInvoices,
            visible_total: visibleTotal
          };
        })
        .filter(Boolean);
    },

    supplierAgingVisibleTotals() {
      return this.filteredSupplierAgingRows.reduce(
        (acc, row) => {
          acc.due_today += Number(row.due_today_amount) || 0;
          acc.overdue += Number(row.overdue_amount) || 0;
          acc.payable += Number(row.visible_total) || 0;
          return acc;
        },
        { due_today: 0, overdue: 0, payable: 0 }
      );
    },

    allSuppliersExpanded() {
      if (!this.filteredSupplierAgingRows.length) return false;
      return this.filteredSupplierAgingRows.every(s => this.expandedSupplierIds.includes(s.supplier_id));
    },

    filteredDailySales() {
      const q = (this.dailySalesSearch || "").trim().toLowerCase();
      if (!q) return this.dailySales;
      return this.dailySales.filter(sale => {
        const ref = String(sale.reference || "").toLowerCase();
        const customer = String(sale.customer_name || "").toLowerCase();
        const salesman = String(sale.salesman || "").toLowerCase();
        const total = String(sale.total != null ? sale.total : "").toLowerCase();
        return (
          ref.includes(q) ||
          customer.includes(q) ||
          salesman.includes(q) ||
          total.includes(q)
        );
      });
    },

    filteredTodayDueCustomers() {
      const q = (this.todayDueSearch || "").trim().toLowerCase();
      if (!q) return this.todayDueCustomers;
      return this.todayDueCustomers.filter(customer => {
        const name = String(customer.customer_name || "").toLowerCase();
        const code = String(customer.code || "").toLowerCase();
        const phone = String(customer.phone || "").toLowerCase();
        const dueDates = (Array.isArray(customer.due_dates) && customer.due_dates.length
          ? customer.due_dates
          : [customer.due_date || ""]
        ).join(" ").toLowerCase();
        const invoiceRefs = Array.isArray(customer.invoices)
          ? customer.invoices.map(inv => String(inv.reference || "")).join(" ").toLowerCase()
          : "";
        return (
          name.includes(q) ||
          code.includes(q) ||
          phone.includes(q) ||
          dueDates.includes(q) ||
          invoiceRefs.includes(q)
        );
      });
    },

    todayDueCustomersTotal() {
      return this.filteredTodayDueCustomers.reduce((sum, row) => sum + (Number(row.due_balance) || 0), 0);
    },

    todayDueCustomersInvoiceTotal() {
      return this.filteredTodayDueCustomers.reduce((sum, row) => sum + (Number(row.invoice_total) || 0), 0);
    },

    todayDueCustomersPaidTotal() {
      return this.filteredTodayDueCustomers.reduce((sum, row) => sum + (Number(row.paid_amount) || 0), 0);
    },

    // Ordered list of section ids for display (saved order + any new sections appended)
    orderedDashboardSections() {
      const saved = this.dashboardSectionOrder || [];
      const defaultIds = this.defaultDashboardSectionIds || [];
      const byId = {};
      defaultIds.forEach(id => { byId[id] = true; });
      const ordered = [];
      saved.forEach(id => {
        if (byId[id]) {
          ordered.push(id);
          delete byId[id];
        }
      });
      defaultIds.forEach(id => {
        if (byId[id]) ordered.push(id);
      });
      const purchaseSectionId = "daily_purchases_returns";
      if (!saved.includes(purchaseSectionId)) {
        const currentIndex = ordered.indexOf(purchaseSectionId);
        if (currentIndex !== -1) ordered.splice(currentIndex, 1);
        const salesIndex = ordered.indexOf("chart_sales_purchases");
        ordered.splice(salesIndex === -1 ? ordered.length : salesIndex + 1, 0, purchaseSectionId);
      }
      const supplierAgingSectionId = "table_supplier_aging";
      if (!saved.includes(supplierAgingSectionId)) {
        const currentIndex = ordered.indexOf(supplierAgingSectionId);
        if (currentIndex !== -1) ordered.splice(currentIndex, 1);
        const stats2Index = ordered.indexOf("stat_cards_2");
        ordered.splice(stats2Index === -1 ? 0 : stats2Index + 1, 0, supplierAgingSectionId);
      }
      const pendingOrdersSectionId = "table_pending_sale_orders";
      if (!saved.includes(pendingOrdersSectionId)) {
        const currentIndex = ordered.indexOf(pendingOrdersSectionId);
        if (currentIndex !== -1) ordered.splice(currentIndex, 1);
        const stats2Index = ordered.indexOf("stat_cards_2");
        ordered.splice(stats2Index === -1 ? 0 : stats2Index + 1, 0, pendingOrdersSectionId);
      }
      const remindersSectionId = "table_further_discount_reminders";
      if (!saved.includes(remindersSectionId)) {
        const currentIndex = ordered.indexOf(remindersSectionId);
        if (currentIndex !== -1) ordered.splice(currentIndex, 1);
        const pendingIdx = ordered.indexOf("table_pending_sale_orders");
        ordered.splice(pendingIdx === -1 ? 0 : pendingIdx + 1, 0, remindersSectionId);
      }
      return ordered.length ? ordered : defaultIds;
    },

    canViewFurtherDiscountReminders() {
      const perms = this.currentUserPermissions || [];
      return perms.includes("further_discount_reminders");
    },

    dashboardFontStyle() {
      const s = {};
      if (this.dashboardFontSize) s.fontSize = this.dashboardFontSize + "px";
      if (this.dashboardFontFamily) s.fontFamily = this.dashboardFontFamily;
      return s;
    },

    summaryPeriodLabel() {
      if (this.periodMode === "daily") return "Daily";
      if (this.periodMode === "monthly") return "Monthly";
      return "Selected Range";
    },

    datePickerRanges() {
      const todayStart = moment().startOf("day").toDate();
      const todayEnd = moment().endOf("day").toDate();
      const yesterdayStart = moment().subtract(1, "day").startOf("day").toDate();
      const yesterdayEnd = moment().subtract(1, "day").endOf("day").toDate();
      const thisMonthStart = moment().startOf("month").toDate();
      const thisMonthEnd = moment().endOf("month").toDate();
      const lastMonthStart = moment().subtract(1, "month").startOf("month").toDate();
      const lastMonthEnd = moment().subtract(1, "month").endOf("month").toDate();
      const last3MonthsStart = moment().subtract(3, "months").startOf("day").toDate();
      const last6MonthsStart = moment().subtract(6, "months").startOf("day").toDate();
      const thisYearStart = moment().startOf("year").toDate();
      const thisYearEnd = moment().endOf("year").toDate();
      const lastYearStart = moment().subtract(1, "year").startOf("year").toDate();
      const lastYearEnd = moment().subtract(1, "year").endOf("year").toDate();

      return {
        "Today": [todayStart, todayEnd],
        "Yesterday": [yesterdayStart, yesterdayEnd],
        "This Month": [thisMonthStart, thisMonthEnd],
        "Last Month": [lastMonthStart, lastMonthEnd],
        "Last 3 Months": [last3MonthsStart, todayEnd],
        "Last 6 Months": [last6MonthsStart, todayEnd],
        "This Year": [thisYearStart, thisYearEnd],
        "Last Year": [lastYearStart, lastYearEnd]
      };
    }
  },
  methods: {
    fmt(d) {
      return moment(d).format("YYYY-MM-DD");
    },

    quick(key) {
      const end = moment().endOf("day");
      let start = end.clone();
      switch (key) {
        case "today": start = end.clone().startOf("day"); break;
        case "7d": start = end.clone().subtract(6, "days").startOf("day"); break;
        case "30d": start = end.clone().subtract(29, "days").startOf("day"); break;
        case "90d": start = end.clone().subtract(89, "days").startOf("day"); break;
        case "mtd": start = moment().startOf("month"); break;
        case "ytd": start = moment().startOf("year"); break;
      }
      this.dateRange = { startDate: start.toDate(), endDate: end.toDate() };
      this.startDate = start.format("YYYY-MM-DD");
      this.endDate = end.format("YYYY-MM-DD");
      if (key === "today") this.periodMode = "daily";
      else if (key === "mtd") this.periodMode = "monthly";
      else this.periodMode = "custom";
      this.all_dashboard_data();
    },

    setDashboardPeriod(mode) {
      if (mode === "daily") this.quick("today");
      else if (mode === "monthly") this.quick("mtd");
    },

    Submit_filter_dateRange() {
      const s = moment(this.dateRange.startDate);
      const e = moment(this.dateRange.endDate);
      this.startDate = s.format("YYYY-MM-DD");
      this.endDate = e.format("YYYY-MM-DD");
      const todayStr = moment().format("YYYY-MM-DD");
      const monthStartStr = moment().startOf("month").format("YYYY-MM-DD");
      const monthEndStr = moment().endOf("month").format("YYYY-MM-DD");
      if (this.startDate === todayStr && this.endDate === todayStr) {
        this.periodMode = "daily";
      } else if (this.startDate === monthStartStr && (this.endDate === todayStr || this.endDate === monthEndStr)) {
        this.periodMode = "monthly";
      } else {
        this.periodMode = "custom";
      }
      this.all_dashboard_data();
    },

    get_data_loaded() {
      if (this.today_mode) {
        const end = moment().endOf("day");
        const start = end.clone().startOf("day");
        this.periodMode = "daily";
        this.startDate = start.format("YYYY-MM-DD");
        this.endDate = end.format("YYYY-MM-DD");
        this.dateRange = { startDate: start.toDate(), endDate: end.toDate() };
      }
    },

    Selected_Warehouse(value) {
      this.warehouse_id = value === null || value === undefined || value === "" ? null : Number(value);
      this.all_dashboard_data();
      this.fetchPendingSaleOrders(1);
      this.fetchFurtherDiscountReminders(1);
    },

    onDiscountRemindersSearchInput() {
      if (this.discountRemindersSearchTimer) clearTimeout(this.discountRemindersSearchTimer);
      this.discountRemindersSearchTimer = setTimeout(() => {
        this.fetchFurtherDiscountReminders(1);
      }, 300);
    },

    discountReminderBadgeClass(status) {
      if (status === "achieved") return "badge-success";
      if (status === "urgent") return "badge-warning";
      if (status === "expired") return "badge-danger";
      return "badge-info";
    },

    fetchFurtherDiscountReminders(page = 1) {
      if (!this.canViewFurtherDiscountReminders) return;
      this.discountRemindersLoading = true;
      const params = {
        page,
        limit: this.discountRemindersPerPage,
        condition_type: this.discountRemindersType
      };
      if (this.discountRemindersSearch) {
        params.search = this.discountRemindersSearch;
      }
      if (this.warehouse_id !== null && this.warehouse_id !== "" && !isNaN(Number(this.warehouse_id))) {
        params.warehouse_id = Number(this.warehouse_id);
      }

      axios
        .get("further-discount-reminders", { params })
        .then(res => {
          const d = res.data || {};
          this.furtherDiscountReminders = d.reminders || [];
          this.discountRemindersSummary = d.summary || this.discountRemindersSummary;
          this.discountRemindersMeta = {
            current_page: Number(d.currentPage || page),
            last_page: Number(d.lastPage || 1),
            per_page: Number(d.perPage || this.discountRemindersPerPage),
            total: Number(d.totalRows || 0)
          };
        })
        .catch(() => {
          this.furtherDiscountReminders = [];
        })
        .finally(() => {
          this.discountRemindersLoading = false;
        });
    },

    onPendingOrdersSearchInput() {
      if (this.pendingOrdersSearchTimer) clearTimeout(this.pendingOrdersSearchTimer);
      this.pendingOrdersSearchTimer = setTimeout(() => {
        this.fetchPendingSaleOrders(1);
      }, 300);
    },

    fetchPendingSaleOrders(page = 1) {
      this.pendingOrdersLoading = true;
      const params = {
        page,
        per_page: this.pendingOrdersPerPage,
        search_by: this.pendingOrdersSearchBy
      };
      if (this.pendingOrdersSearch) {
        params.search = this.pendingOrdersSearch;
      }
      if (this.warehouse_id !== null && this.warehouse_id !== "" && !isNaN(Number(this.warehouse_id))) {
        params.warehouse_id = Number(this.warehouse_id);
      }

      axios
        .get("dashboard/pending-sale-orders", { params })
        .then(res => {
          const d = res.data || {};
          this.pendingSaleOrders = d.items || [];
          this.pendingOrdersMeta = d.meta || this.pendingOrdersMeta;
        })
        .catch(() => {
          this.pendingSaleOrders = [];
        })
        .finally(() => {
          this.pendingOrdersLoading = false;
        });
    },

    isSupplierExpanded(supplierId) {
      return this.expandedSupplierIds.includes(supplierId);
    },

    toggleSupplierExpanded(supplierId) {
      const idx = this.expandedSupplierIds.indexOf(supplierId);
      if (idx === -1) {
        this.expandedSupplierIds.push(supplierId);
      } else {
        this.expandedSupplierIds.splice(idx, 1);
      }
    },

    toggleExpandAllSuppliers() {
      if (this.allSuppliersExpanded) {
        this.expandedSupplierIds = [];
      } else {
        this.expandedSupplierIds = this.filteredSupplierAgingRows.map(s => s.supplier_id);
      }
    },

    all_dashboard_data() {
      // Show full-page loading spinner while fetching dashboard data
      this.loading = true;
      this.get_data_loaded();
      const params = {
        to: this.endDate,
        from: this.startDate
      };
      if (this.warehouse_id !== null && this.warehouse_id !== "" && !isNaN(Number(this.warehouse_id))) {
        params.warehouse_id = Number(this.warehouse_id);
      }
      axios
        .get("/dashboard_data", { params })
        .then(response => {
          this.today_mode = false;
          const responseData = response.data;
          const seriesSalesName = this.$t('Sales');
          const seriesPurchasesName = this.$t('Purchases');
          const amountLabel = this.$t('Amount');
          const totalSalesLabel = this.$t('Total_Sales');
          const salesLabel = this.$t('Sales');
          const paymentSentName = this.$t('Payment_Sent');
          const paymentReceivedName = this.$t('Payment_Received');

          // Ensure numeric values are properly converted (backend now returns raw numbers)
          const reportData = response.data.report_dashboard.original.report;
          this.report_today = {
            ...reportData,
            today_sales: Number(reportData.today_sales) || 0,
            sales_due: Number(reportData.sales_due) || 0,
            return_sales: Number(reportData.return_sales) || 0,
            today_purchases: Number(reportData.today_purchases) || 0,
            purchase_due: Number(reportData.purchase_due) || 0,
            return_purchases: Number(reportData.return_purchases) || 0,
            today_profit: Number(reportData.today_profit) || 0,
            today_invoices: Number(reportData.today_invoices) || 0,
          };
          this.warehouses = Array.isArray(response.data.warehouses)
            ? response.data.warehouses.map(w => ({ ...w, id: Number(w.id) }))
            : [];
          this.stock_alerts = response.data.report_dashboard.original.stock_alert;
          this.products = response.data.report_dashboard.original.products;
          this.sales = response.data.report_dashboard.original.last_sales;
          this.dailySales = Array.isArray(response.data.daily_sales) ? response.data.daily_sales : [];
          this.dailySaleReturns = Array.isArray(response.data.daily_sale_returns) ? response.data.daily_sale_returns : [];
          this.dailyPurchases = Array.isArray(response.data.daily_purchases) ? response.data.daily_purchases : [];
          this.dailyPurchaseReturns = Array.isArray(response.data.daily_purchase_returns) ? response.data.daily_purchase_returns : [];
          this.todayDueDate = response.data.today_due_date || (this.startDate === this.endDate ? this.startDate : `${this.startDate} to ${this.endDate}`);
          this.todayDueCustomers = Array.isArray(response.data.today_due_customers) ? response.data.today_due_customers : [];
          if (response.data.supplier_aging) {
            this.supplierAging = response.data.supplier_aging;
            const dueTodayIds = (response.data.supplier_aging.suppliers || [])
              .filter(s => s.due_today_count > 0)
              .map(s => s.supplier_id);
            this.expandedSupplierIds = dueTodayIds;
          }

          // Process Sales by Payment data (filtered by date and warehouse)
          if (response.data.sales_by_payment && Array.isArray(response.data.sales_by_payment)) {
            // Backend returns complete data with percentages, use it directly
            this.sales_by_payment = response.data.sales_by_payment.map(payment => ({
              name: payment.name,
              amount: Number(payment.amount) || 0,
              percentage: Number(payment.percentage) || 0,
              color: payment.color || 'grey'
            }));
          }

          // Process Stock Value data (filtered by warehouse only)
          if (response.data.stock_value) {
            this.stock_value = {
              by_cost: Number(response.data.stock_value.by_cost) || 0,
              by_retail: Number(response.data.stock_value.by_retail) || 0,
              by_wholesale: Number(response.data.stock_value.by_wholesale) || 0
            };
          }

          

          // Sales & Purchases Chart (Bar Chart)
          this.chartSalesSeries = [
            {
              name: seriesSalesName,
              data: responseData.sales.original.data
            },
            {
              name: seriesPurchasesName,
              data: responseData.purchases.original.data
            }
          ];
          this.chartSalesOptions = {
            chart: {
              type: "bar",
              toolbar: { show: true },
              fontFamily: "inherit"
            },
            colors: ["#8B5CF6", "#DDD6FE"],
            plotOptions: {
              bar: {
                horizontal: false,
                columnWidth: "55%",
                borderRadius: 8,
                dataLabels: {
                  position: "top"
                }
              }
            },
            dataLabels: {
              enabled: false
            },
            stroke: {
              show: true,
              width: 2,
              colors: ["transparent"]
            },
            xaxis: {
              categories: responseData.sales.original.days,
              labels: {
                rotate: -45,
                style: {
                  fontSize: "12px"
                }
              }
            },
            yaxis: {
              title: {
                text: amountLabel
              },
              labels: {
                formatter: (value) => {
                  try {
                    return this.formatPriceDisplay(value, 2);
                  } catch (e) {
                    var n = Number(value);
                    if (isNaN(n)) return value;
                    var s = n.toFixed(2);
                    return s.replace(/\.00$/, "");
                  }
                }
              }
            },
            fill: {
              opacity: 1
            },
            tooltip: {
              y: {
                formatter: (val) => {
                  try {
                    return this.formatPriceDisplay(val, 2);
                  } catch (e) {
                    var n = Number(val);
                    if (isNaN(n)) return val;
                    var s = n.toFixed(2);
                    return s.replace(/\.00$/, "");
                  }
                }
              }
            },
            legend: {
              position: "bottom",
              horizontalAlign: "center",
              fontSize: "14px",
              fontFamily: "inherit",
              fontWeight: 500,
              markers: {
                width: 12,
                height: 12,
                radius: 6
              },
              itemMargin: {
                horizontal: 15
              }
            },
            grid: {
              borderColor: "#e0e6ed",
              strokeDashArray: 5,
              xaxis: {
                lines: {
                  show: true
                }
              },
              yaxis: {
                lines: {
                  show: true
                }
              },
              padding: {
                top: 0,
                right: 0,
                bottom: 0,
                left: 0
              }
            }
          };

          // Top Selling Products Chart (Donut Chart)
          const productData = responseData.product_report.original;
          this.chartProductSeries = productData.map(item => item.value);
          this.chartProductOptions = {
            chart: {
              type: "donut",
              fontFamily: "inherit"
            },
            labels: productData.map(item => item.name),
            // Use a vibrant, highÔÇæcontrast palette so each top product is clearly distinct
            colors: ["#6366F1", "#10B981", "#F59E0B", "#EF4444", "#EC4899"],
            legend: {
              position: "bottom",
              fontSize: "12px"
            },
            dataLabels: {
              enabled: true,
              formatter: function(val) {
                return Math.floor(val) + "%";
              }
            },
            plotOptions: {
              pie: {
                donut: {
                  size: "65%",
                  labels: {
                    show: true,
                    total: {
                      show: true,
                      label: totalSalesLabel,
                      formatter: function() {
                        return Math.floor(productData.reduce((sum, item) => sum + item.value, 0));
                      }
                    }
                  }
                }
              }
            },
            tooltip: {
              y: {
                formatter: function(val) {
                  return Math.floor(val) + " " + salesLabel;
                }
              }
            }
          };

          // Top Customers Chart (Pie Chart)
          const customerData = responseData.customers.original;
          this.chartCustomerSeries = customerData.map(item => item.value);
          this.chartCustomerOptions = {
            chart: {
              type: "pie",
              fontFamily: "inherit"
            },
            labels: customerData.map(item => item.name),
            colors: ["#8B5CF6", "#A78BFA", "#C4B5FD", "#DDD6FE", "#EDE9FE"],
            legend: {
              position: "bottom",
              fontSize: "12px"
            },
            dataLabels: {
              enabled: true,
              formatter: function(val) {
                return Math.floor(val) + "%";
              }
            },
            tooltip: {
              y: {
                formatter: function(val) {
                  return Math.floor(val) + " " + salesLabel;
                }
              }
            }
          };

          // Payment Sent/Received Chart (Area Chart)
          this.chartPaymentSeries = [
            {
              name: paymentSentName,
              data: responseData.payments.original.payment_sent
            },
            {
              name: paymentReceivedName,
              data: responseData.payments.original.payment_received
            }
          ];
          this.chartPaymentOptions = {
            chart: {
              type: "area",
              toolbar: { show: true },
              fontFamily: "inherit"
            },
            colors: ["#EF4444", "#10B981"],
            dataLabels: {
              enabled: false
            },
            stroke: {
              curve: "smooth",
              width: 3
            },
            xaxis: {
              categories: responseData.payments.original.days,
              labels: {
                rotate: -45,
                style: {
                  fontSize: "12px"
                }
              }
            },
            yaxis: {
              title: {
                text: amountLabel
              },
              labels: {
                formatter: (value) => {
                  try {
                    return this.formatPriceDisplay(value, 2);
                  } catch (e) {
                    var n = Number(value);
                    if (isNaN(n)) return value;
                    var s = n.toFixed(2);
                    return s.replace(/\.00$/, "");
                  }
                }
              }
            },
            fill: {
              type: "gradient",
              gradient: {
                shadeIntensity: 1,
                opacityFrom: 0.7,
                opacityTo: 0.3,
                stops: [0, 90, 100]
              }
            },
            tooltip: {
              y: {
                formatter: (val) => {
                  try {
                    return this.formatPriceDisplay(val, 2);
                  } catch (e) {
                    var n = Number(val);
                    if (isNaN(n)) return val;
                    var s = n.toFixed(2);
                    return s.replace(/\.00$/, "");
                  }
                }
              }
            },
            legend: {
              position: "bottom",
              horizontalAlign: "center",
              fontSize: "14px",
              fontFamily: "inherit",
              fontWeight: 500,
              markers: {
                width: 12,
                height: 12,
                radius: 6
              },
              itemMargin: {
                horizontal: 15
              }
            },
            grid: {
              borderColor: "#e0e6ed",
              strokeDashArray: 5,
              xaxis: {
                lines: {
                  show: true
                }
              },
              yaxis: {
                lines: {
                  show: true
                }
              }
            }
          };

          // Hide loading only after all dashboard data and chart configs are ready
          this.loading = false;
        })
        .catch(() => {
          this.today_mode = false;
          // Hide loading even if the request fails
          this.loading = false;
        });
    },

    GetMonth() {
      const months = ["January", "February", "March", "April", "May", "June", "July", "August", "September", "October", "November", "December"];
      this.CurrentMonth = months[new Date().getMonth()];
    },

    formatNumber(number, dec) {
      const value = (typeof number === "string" ? number : number.toString()).split(".");
      if (dec <= 0) return value[0];
      let f = value[1] || "";
      if (f.length > dec) return `${value[0]}.${f.substr(0, dec)}`;
      while (f.length < dec) f += "0";
      return `${value[0]}.${f}`;
    },

    // Price formatting for display only (does NOT affect calculations or stored values)
    // Uses the global/system price_format setting when available; otherwise falls back
    // to the existing toLocaleString behavior to preserve current behavior.
    formatPriceDisplay(number, dec) {
      try {
        const decimals = Number.isInteger(dec) ? dec : 2;
        const n = Number(number || 0);
        const key = this.price_format_key || getPriceFormatSetting({ store: this.$store });
        if (key) {
          this.price_format_key = key;
        }
        const effectiveKey = key || null;
        return formatPriceDisplayHelper(n, decimals, effectiveKey);
      } catch (e) {
        const n = Number(number || 0);
        return n.toLocaleString(undefined, { maximumFractionDigits: dec || 2 });
      }
    },

    formatPriceWithSymbol(symbol, number, dec) {
      try {
        const safeSymbol = symbol || (this.currentUser && this.currentUser.currency) || "";
        const value = this.formatPriceDisplay(number, dec);
        return safeSymbol ? `${safeSymbol} ${value}` : value;
      } catch (e) {
        const safeSymbol = symbol || "";
        const value = this.formatPriceDisplay(number, dec);
        return safeSymbol ? `${safeSymbol} ${value}` : value;
      }
    },

    loadDefaultDateRangeSetting() {
      return axios
        .get("get_Settings_data")
        .then(response => {
          const settings = (response.data && response.data.settings) || {};
          // Always open Dashboard on Daily (Today) first
          this.defaultDateRange = "today";
          // Apply dashboard widget order from System Settings
          const raw = settings.dashboard_section_order;
          let order = [];
          try {
            if (raw && typeof raw === "string") order = JSON.parse(raw);
            else if (Array.isArray(raw)) order = raw;
          } catch (e) {}
          this.dashboardSectionOrder = order;
          this.dashboardFontSize = settings.dashboard_font_size || "";
          this.dashboardFontFamily = settings.dashboard_font_family || "";
          return this.defaultDateRange;
        })
        .catch(() => {
          this.defaultDateRange = "today";
          return "today";
        });
    },
  },
  async mounted() {
    const range = await this.loadDefaultDateRangeSetting();
    this.defaultDateRange = range;
    await this.all_dashboard_data();
    this.fetchPendingSaleOrders(1);
    this.fetchFurtherDiscountReminders(1);
    this.GetMonth();
  }
};
</script>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount, getCurrentInstance, watch } from "vue";

const MOBILE_MQ = "(max-width: 767px)";
const DASHBOARD_TABBAR_BODY_CLASS = "dashboard-mobile-tabbar";

const _inst = getCurrentInstance();
const vm = _inst && _inst.proxy;
const store = vm && vm.$store;

const isMobileViewport = ref(false);

const chartHeight = computed(() => (isMobileViewport.value ? 260 : 350));

const currentUserPermissions = computed(() => (store && store.getters.currentUserPermissions) || []);

function syncDashboardTabbarBodyClass() {
  if (typeof document === "undefined") return;
  const perms = currentUserPermissions.value;
  const show =
    isMobileViewport.value &&
    Array.isArray(perms) &&
    perms.includes("dashboard");
  document.body.classList.toggle(DASHBOARD_TABBAR_BODY_CLASS, show);
}

watch([isMobileViewport, currentUserPermissions], syncDashboardTabbarBodyClass, {
  immediate: true
});

// Matches Sidebar.vue > Reports parent menu visibility (any → show Reports / quick link)
const REPORTS_MENU_PERMISSIONS = [
  "Reports_payments_Sales",
  "Reports_payments_Purchases",
  "Reports_payments_Sale_Returns",
  "Reports_payments_purchase_Return",
  "Warehouse_report",
  "Reports_profit",
  "analytics_report",
  "Stock_Inventory_Valuation",
  "inventory_valuation",
  "expenses_report",
  "deposits_report",
  "Reports_purchase",
  "Reports_quantity_alerts",
  "Reports_sales",
  "product_sales_report",
  "product_purchases_report",
  "Reports_suppliers",
  "Top_Suppliers_Report",
  "Reports_customers",
  "Top_products",
  "inactive_customers_report",
  "Top_customers",
  "report_device_management",
  "users_report",
  "product_report",
  "zeroSalesProducts",
  "Dead_Stock_Report",
  "Stock_Aging_Report",
  "Stock_Transfer_Report",
  "discount_summary_report",
  "Stock_Adjustment_Report",
  "customer_loyalty_points_report",
  "tax_summary_report",
  "draft_invoices_report",
  "report_transactions",
  "cash_flow_report",
  "report_attendance_summary",
  "seller_report",
  "report_sales_by_category",
  "report_sales_by_brand",
  "report_error_logs",
  "cash_register_report",
  "report_warranty",
  "stock_report",
  "internal_location_report",
  "negative_stock_report",
  "return_ratio_report",
  "service_jobs",
  "service_jobs_report",
  "checklist_completion_report",
  "customer_maintenance_history_report"
];

function hasPerm(keys) {
  const perms = currentUserPermissions.value;
  if (!keys || !keys.length) return false;
  return keys.some((k) => perms.includes(k));
}

const mobileQuickModules = computed(() => {
  if (!vm) return [];
  const $t = vm.$t.bind(vm);
  const rows = [];
  const push = (keys, to, iconName, toneClass, labelKey, fallback) => {
    if (!hasPerm(keys)) return;
    const label = $t(labelKey) || fallback;
    rows.push({
      key: `${to}::${labelKey}`,
      to,
      iconName,
      toneClass,
      label
    });
  };

  push(["Pos_view"], "/app/pos", "calculator", "tone-purple", "POS", "POS");
  push(["Sales_view"], "/app/sales/list", "shopping-cart", "tone-violet", "Sales", "Sales");
  push(["Sale_Returns_view"], "/app/sale_return/list", "chevron-right", "tone-amber", "SalesReturn", "Sales return");
  push(["Purchases_view"], "/app/purchases/list", "shopping-cart", "tone-green", "Purchases", "Purchases");
  push(["Purchase_Returns_view"], "/app/purchase_return/list", "chevron-left", "tone-orange", "PurchasesReturn", "Purchase returns");
  push(["products_view"], "/app/products/list", "package", "tone-teal", "productsList", "Products");
  push(["Quotations_view"], "/app/quotations/list", "shopping-basket", "tone-amber", "Quotations", "Quotations");
  push(["transfer_view"], "/app/transfers/list", "arrow-left", "tone-slate", "StockTransfers", "Transfers");
  push(["Customers_view"], "/app/People/Customers", "users", "tone-blue", "Customers", "Customers");
  push(["Suppliers_view"], "/app/People/Suppliers", "users", "tone-slate", "Suppliers", "Suppliers");
  push(["adjustment_view"], "/app/adjustments/list", "map-pin", "tone-cyan", "StockAdjustement", "Adjustments");
  push(["damage_view"], "/app/damages/list", "shopping-bag", "tone-rose", "Damages", "Damages");
  push(["expense_view"], "/app/expenses/list", "wallet", "tone-teal", "Expenses", "Expenses");
  push(["deposit_view"], "/app/deposits/list", "wallet", "tone-emerald", "List_Deposit", "Deposits");
  push(["AI_Reports"], "/app/reports/ai_reports", "lightbulb", "tone-violet", "AI_Reports", "AI Reports");
  push(REPORTS_MENU_PERMISSIONS, "/app/reports/profit_and_loss", "trending-up", "tone-rose", "Reports", "Reports");

  return rows;
});

const mobileTabBarItems = computed(() => {
  if (!vm) return [];
  const $t = vm.$t.bind(vm);
  const perms = currentUserPermissions.value;
  const hasReports = REPORTS_MENU_PERMISSIONS.some((p) => perms.includes(p));
  const settingsTo = perms.includes("setting_system") ? "/app/settings/System_settings" : "/app/profile";
  const settingsLabel = perms.includes("setting_system")
    ? $t("Settings") || "Settings"
    : $t("profil") || "Account";

  return [
    {
      to: "/app/dashboard",
      label: $t("dashboard") || "Home",
      iconName: "bar-chart",
      exact: true,
      show: true
    },
    {
      to: "/app/sales/list",
      label: $t("Sales") || "Orders",
      iconName: "shopping-cart",
      exact: false,
      show: perms.includes("Sales_view")
    },
    {
      to: "/app/products/list",
      label: $t("Products") || "Stock",
      iconName: "package",
      exact: false,
      show: perms.includes("products_view")
    },
    {
      to: "/app/reports",
      label: $t("Reports") || "Reports",
      iconName: "trending-up",
      exact: false,
      show: hasReports
    },
    {
      to: settingsTo,
      label: settingsLabel,
      iconName: "settings",
      exact: false,
      show: true
    }
  ];
});

/** Visible tabs only (no v-show placeholders) so flex width and keys stay stable */
const mobileTabBarItemsFiltered = computed(() =>
  mobileTabBarItems.value
    .filter((t) => t.show)
    .map((t, i) => ({
      key: `tab-${t.to}-${i}`,
      to: t.to,
      label: t.label,
      iconName: t.iconName,
      exact: t.exact
    }))
);

let mqCleanup = null;

onMounted(() => {
  if (typeof window === "undefined" || !window.matchMedia) return;
  const mq = window.matchMedia(MOBILE_MQ);
  const apply = () => {
    isMobileViewport.value = mq.matches;
  };
  apply();
  mq.addEventListener("change", apply);
  mqCleanup = () => mq.removeEventListener("change", apply);
});

onBeforeUnmount(() => {
  if (mqCleanup) mqCleanup();
  if (typeof document !== "undefined") {
    document.body.classList.remove(DASHBOARD_TABBAR_BODY_CLASS);
  }
});
</script>

<style scoped>
/* Dashboard static layout */
.dashboard-static {
  min-height: 0;
}

/* Dashboard Header */
.dashboard-header {
  background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
  padding: 2rem;
  border-radius: 12px;
  color: white;
  box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
}

.dashboard-header h2 {
  color: white !important;
  font-weight: 600;
}

.welcome-text {
  color: #FFFFFF !important;
  font-size: 1rem;
  font-weight: 500;
}

.dashboard-header-filters {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  flex-wrap: wrap;
}

.dashboard-period-filter {
  display: inline-flex;
  flex: 0 0 auto;
  padding: 3px;
  border-radius: 8px;
  background: rgba(255, 255, 255, 0.18);
}

.dashboard-period-btn {
  min-width: 72px;
  padding: 0.45rem 0.7rem;
  border: 0;
  border-radius: 6px;
  background: transparent;
  color: rgba(255, 255, 255, 0.85);
  font-weight: 600;
  cursor: pointer;
}

.dashboard-period-btn.active {
  background: white;
  color: #6f42c1;
  box-shadow: 0 2px 6px rgba(0, 0, 0, 0.14);
}

.dashboard-period-btn:focus {
  outline: none;
}

.warehouse-filter {
  display: inline-block;
  flex: 0 0 auto;
  min-width: 279px;
  max-width: 380px;
  position: relative;
}

.date-range-filter {
  display: inline-block;
  flex: 0 0 auto;
  min-width: 280px;
  max-width: 380px;
  position: relative;
}

.date-range-filter >>> .vue-daterange-picker {
  width: 100% !important;
}

.date-picker-header-btn {
  background: rgba(255, 255, 255, 0.2) !important;
  border: none !important;
  border-radius: 8px !important;
  padding: 0.5rem 1rem !important;
  font-weight: 600 !important;
  color: white !important;
  transition: all 0.3s ease !important;
  width: 100%;
  text-align: left;
  display: flex;
  align-items: center;
  cursor: pointer;
  font-size: 0.95rem;
}

.date-picker-header-btn:hover {
  background: rgba(255, 255, 255, 0.3) !important;
  color: white !important;
}

.date-picker-header-btn:focus,
.date-picker-header-btn:active {
  background: rgba(255, 255, 255, 0.3) !important;
  color: white !important;
  outline: none;
  box-shadow: none !important;
}

.date-picker-header-btn i {
  color: white;
  margin-right: 0.5rem;
}

.date-picker-header-btn span {
  flex: 1;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

/* Warehouse Filter Styles - Match Date Range Filter */
.warehouse-filter >>> .v-select {
  width: 100%;
  background: transparent !important;
}

.warehouse-filter >>> .v-select .vs__dropdown-toggle {
  background: rgba(255, 255, 255, 0.2) !important;
  background-color: rgba(255, 255, 255, 0.2) !important;
  border: none !important;
  border-radius: 8px !important;
  padding: 0.5rem 1rem !important;
  min-height: auto !important;
  height: auto !important;
  cursor: pointer;
  transition: all 0.3s ease !important;
  display: flex !important;
  align-items: center !important;
}

.warehouse-filter >>> .v-select .vs__dropdown-toggle * {
  background: transparent !important;
  background-color: transparent !important;
}

.warehouse-filter >>> .v-select .vs__dropdown-toggle:hover {
  background: rgba(255, 255, 255, 0.3) !important;
}

.warehouse-filter >>> .v-select .vs__dropdown-toggle:focus,
.warehouse-filter >>> .v-select .vs__dropdown-toggle:active {
  background: rgba(255, 255, 255, 0.3) !important;
  outline: none;
  box-shadow: none !important;
}

.warehouse-filter >>> .v-select .vs__selected-options {
  padding: 0 !important;
  margin: 0 !important;
  display: flex;
  align-items: center;
  flex: 1;
  flex-wrap: nowrap !important;
  min-width: 0 !important;
  overflow: hidden;
}

.warehouse-filter >>> .v-select .vs__selected-options .vs__selected {
  color: white !important;
  font-weight: 600 !important;
  font-size: 0.9rem !important;
  margin: 0 !important;
  padding: 0 !important;
  background: transparent !important;
  border: none !important;
  display: flex;
  align-items: center;
  min-width: 0;
  max-width: 100%;
  overflow: hidden;
}

.warehouse-filter >>> .v-select.vs--single:not(.vs--open) .vs__selected + .vs__search {
  width: 0 !important;
  min-width: 0 !important;
  flex: 0 0 0 !important;
  padding: 0 !important;
  margin: 0 !important;
}

.warehouse-option-icon {
  flex-shrink: 0;
  width: 15px;
  height: 15px;
}

.warehouse-selected-label {
  display: inline-block;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  min-width: 0;
}

.warehouse-option-label {
  white-space: normal;
  line-height: 1.3;
  text-align: left;
}

.warehouse-filter >>> .v-select .vs__selected-options .vs__selected i {
  color: white;
  margin-right: 0.5rem;
  flex-shrink: 0;
}

.warehouse-filter >>> .v-select .vs__search,
.warehouse-filter >>> .v-select .vs__search:focus {
  color: white !important;
  font-weight: 600 !important;
  font-size: 0.95rem !important;
  padding: 0 !important;
  margin: 0 !important;
  background: transparent !important;
  border: none !important;
  height: auto !important;
  line-height: 1.5 !important;
  min-width: 0;
}

.warehouse-filter >>> .v-select .vs__search::placeholder {
  color: rgba(255, 255, 255, 0.75) !important;
  font-weight: 600 !important;
}

.warehouse-filter >>> .v-select .vs__actions {
  padding: 0 !important;
  margin-left: 0.5rem;
  flex-shrink: 0;
}

.warehouse-filter >>> .v-select .vs__clear {
  fill: white !important;
  margin-right: 0.5rem;
}

.warehouse-filter >>> .v-select .vs__open-indicator {
  fill: white !important;
}

.warehouse-filter >>> .v-select .vs__dropdown-menu {
  z-index: 2056 !important;
  background: #ffffff !important;
  border-radius: 8px !important;
  box-shadow: 0 8px 24px rgba(15, 23, 42, 0.16) !important;
  border: 1px solid #e0e6ed !important;
  margin-top: 0.5rem !important;
  min-width: 100% !important;
  width: max-content !important;
  max-width: min(440px, 90vw) !important;
  max-height: 320px !important;
  overflow-y: auto !important;
  text-align: left !important;
}

.warehouse-filter >>> .v-select .vs__dropdown-option {
  padding: 0.65rem 1rem !important;
  color: #1f2937 !important;
  font-size: 0.875rem !important;
  display: flex;
  align-items: center;
  white-space: normal !important;
}

.warehouse-filter >>> .v-select .vs__dropdown-option--highlight {
  background: #8B5CF6 !important;
  color: white !important;
}

.warehouse-filter >>> .v-select .vs__dropdown-option--highlight i {
  color: white !important;
}

/* Filter Card */
.filter-card {
  background: white;
  padding: 1.5rem;
  border-radius: 12px;
  box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
}

.form-label {
  font-size: 0.875rem;
  margin-bottom: 0.5rem;
}

.date-picker-btn {
  border: 1px solid #e0e6ed;
  transition: all 0.3s ease;
}

.date-picker-btn:hover {
  border-color: #8B5CF6;
  color: #8B5CF6;
}

.quick-wrap .btn {
  min-width: 58px;
  border-radius: 6px;
  transition: all 0.3s ease;
}

.quick-wrap .btn:hover {
  transform: translateY(-2px);
  box-shadow: 0 4px 8px rgba(139, 92, 246, 0.2);
}

/* Stat Cards */
.dashboard-static .stat-card {
  min-height: 120px;
}

.stat-card {
  background: white;
  border-radius: 12px;
  padding: 1.5rem;
  display: flex;
  align-items: center;
  transition: all 0.3s ease;
  box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
  height: 100%;
  cursor: pointer;
  text-decoration: none;
  color: inherit;
}

.stat-card:hover {
  transform: translateY(-5px);
  box-shadow: 0 8px 16px rgba(0, 0, 0, 0.1);
  text-decoration: none;
  color: inherit;
}

.stat-card-icon {
  width: 60px;
  height: 60px;
  border-radius: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 1.5rem;
  margin-right: 1rem;
  flex-shrink: 0;
}

.sales-card .stat-card-icon {
  background: linear-gradient(135deg, #8B5CF6 0%, #A78BFA 100%);
  color: white;
}

.purchases-card .stat-card-icon {
  background: linear-gradient(135deg, #10B981 0%, #34D399 100%);
  color: white;
}

.sales-due-card .stat-card-icon {
  background: linear-gradient(135deg, #0ea5e9 0%, #38bdf8 100%);
  color: white;
}

.purchase-due-card .stat-card-icon {
  background: linear-gradient(135deg, #f97316 0%, #fdba74 100%);
  color: white;
}

.invoices-card .stat-card-icon {
  background: linear-gradient(135deg, #a855f7 0%, #d8b4fe 100%);
  color: white;
}

.profit-card .stat-card-icon {
  background: linear-gradient(135deg, #16a34a 0%, #4ade80 100%);
  color: white;
}

.returns-card .stat-card-icon {
  background: linear-gradient(135deg, #F59E0B 0%, #FBBF24 100%);
  color: white;
}

.revenue-card .stat-card-icon {
  background: linear-gradient(135deg, #EF4444 0%, #F87171 100%);
  color: white;
}

.stat-card-content {
  flex: 1;
}

.stat-card-label {
  color: #6b7280;
  font-size: 0.875rem;
  margin: 0 0 0.25rem 0;
  font-weight: 500;
}

.stat-card-value {
  color: #1f2937;
  font-size: 0.9rem;
  font-weight: 700;
  margin: 0 0 0.5rem 0;
  overflow: hidden;
  text-overflow: ellipsis;
}

.stat-card-link {
  color: #8B5CF6;
  font-size: 0.875rem;
  text-decoration: none;
  font-weight: 500;
  display: inline-flex;
  align-items: center;
  transition: all 0.3s ease;
  white-space: nowrap;
}

.stat-card-link:hover {
  color: #6D28D9;
  text-decoration: none;
}

/* Info Cards (Sales by Payment & Stock Value) */
.info-card {
  background: white;
  border-radius: 12px;
  box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
  transition: all 0.3s ease;
  height: 100%;
  display: flex;
  flex-direction: column;
}

.info-card:hover {
  box-shadow: 0 8px 16px rgba(0, 0, 0, 0.1);
}

.info-card-header {
  padding: 1.5rem;
  border-bottom: 1px solid #e0e6ed;
  display: flex;
  justify-content: space-between;
  align-items: center;
}

.info-card-title {
  font-size: 1.125rem;
  font-weight: 600;
  color: #1f2937;
  margin: 0;
}

.info-card-menu {
  color: #6b7280;
  cursor: pointer;
  font-size: 1.25rem;
  transition: color 0.3s ease;
}

.info-card-menu:hover {
  color: #1f2937;
}

.info-card-body {
  padding: 1.5rem;
  flex: 1;
}

.info-card-item {
  margin-bottom: 1.5rem;
}

.info-card-item:last-child {
  margin-bottom: 0;
}

.info-card-item-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 0.5rem;
}

.info-card-item-label {
  display: flex;
  align-items: center;
  font-size: 0.875rem;
  color: #6b7280;
  font-weight: 500;
}

.info-card-dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  margin-right: 0.75rem;
  flex-shrink: 0;
}

.dot-orange {
  background: #F59E0B;
}

.dot-blue {
  background: #3B82F6;
}

.dot-green {
  background: #10B981;
}

.dot-grey {
  background: #6B7280;
}

.info-card-item-value {
  font-size: 0.875rem;
  font-weight: 600;
  color: #1f2937;
  text-align: right;
}

.info-card-percentage {
  color: #6b7280;
  font-weight: 500;
  margin-left: 0.25rem;
}

.info-card-progress {
  width: 100%;
  height: 8px;
  background: #f3f4f6;
  border-radius: 4px;
  overflow: hidden;
}

.info-card-progress-bar {
  height: 100%;
  border-radius: 4px;
  transition: width 0.3s ease;
}

.progress-orange {
  background: #F59E0B;
}

.progress-blue {
  background: #3B82F6;
}

.progress-green {
  background: #10B981;
}

.progress-grey {
  background: #6B7280;
}

/* Stock Value Item Styles */
.stock-value-item {
  padding: 1rem 0;
  border-bottom: 1px solid #f3f4f6;
}

.stock-value-item:last-child {
  border-bottom: none;
  padding-bottom: 0;
}

.stock-value-item:first-child {
  padding-top: 0;
}

.info-card-icon {
  width: 40px;
  height: 40px;
  border-radius: 8px;
  display: flex;
  align-items: center;
  justify-content: center;
  margin-right: 0.75rem;
  flex-shrink: 0;
  font-size: 1.125rem;
  color: white;
}

.stock-icon-cost {
  background: linear-gradient(135deg, #3B82F6 0%, #60A5FA 100%);
}

.stock-icon-retail {
  background: linear-gradient(135deg, #F59E0B 0%, #FBBF24 100%);
}

.stock-icon-wholesale {
  background: linear-gradient(135deg, #8B5CF6 0%, #A78BFA 100%);
}

.stock-value-item .info-card-item-label {
  font-size: 0.875rem;
  color: #6b7280;
}

.stock-value-item .info-card-item-value {
  font-size: 1rem;
  font-weight: 700;
  color: #1f2937;
}

/* Chart Cards */
.chart-card {
  background: white;
  border-radius: 12px;
  box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
  overflow: visible; /* allow dropdowns (date range) to be fully visible */
  transition: all 0.3s ease;
  display: flex;
  flex-direction: column;
  height: 100%;
}

.chart-card:hover {
  box-shadow: 0 8px 16px rgba(0, 0, 0, 0.1);
}

.chart-card-header {
  padding: 1.5rem;
  border-bottom: 1px solid #e0e6ed;
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 1rem;
}

.chart-card-header-filter {
  margin-left: auto;
}

/* Style the embedded date-range input nicely inside the chart header */
.chart-card-header-filter >>> .form-control.reportrange-text {
  background: transparent !important;
  border: none !important;
  padding: 0 !important;
  height: auto !important;
  box-shadow: none !important;
}

.chart-card-header-filter >>> .daterangepicker {
  z-index: 2055 !important;
}

.chart-card-header .btn {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  transition: all 0.3s ease;
}

.chart-card-header .btn:hover {
  transform: translateY(-2px);
  box-shadow: 0 4px 8px rgba(139, 92, 246, 0.2);
}

.chart-card-title {
  font-size: 1.125rem;
  font-weight: 600;
  color: #1f2937;
  margin: 0;
}

.dashboard-transaction-card {
  min-height: 390px;
  overflow: hidden;
}

.dashboard-transaction-header {
  flex-wrap: nowrap;
}

.dashboard-transaction-table-wrap {
  flex: 1;
  max-height: 430px;
  overflow: auto;
}

.dashboard-transaction-table {
  min-width: 620px;
  font-size: 0.82rem;
}

.dashboard-transaction-table thead th {
  position: sticky;
  top: 0;
  z-index: 1;
  padding: 0.75rem;
  border-top: 0;
  background: #f8fafc;
  color: #475569;
  font-size: 0.75rem;
  white-space: nowrap;
}

.dashboard-transaction-table tbody td {
  padding: 0.75rem;
  vertical-align: middle;
}

.dashboard-detail-icon {
  width: 34px;
  height: 32px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 0;
}

.dashboard-card-search-bar {
  padding: 0.65rem 1.25rem;
  border-bottom: 1px solid #e0e6ed;
  background: #f8fafc;
}

.dashboard-due-search-wrap {
  position: relative;
  display: inline-flex;
  align-items: center;
  min-width: 240px;
}

.dashboard-due-search-icon {
  position: absolute;
  left: 10px;
  width: 14px;
  height: 14px;
  color: #94a3b8;
  pointer-events: none;
}

.dashboard-due-search-input {
  padding-left: 30px;
  padding-right: 26px;
  border-radius: 8px;
  border: 1px solid #d1d5db;
  font-size: 0.82rem;
  height: 32px;
  min-width: 240px;
}

.dashboard-due-search-input:focus {
  border-color: #8B5CF6;
  box-shadow: 0 0 0 2px rgba(139, 92, 246, 0.15);
}

.dashboard-due-search-clear {
  position: absolute;
  right: 6px;
  border: none;
  background: transparent;
  color: #94a3b8;
  font-size: 16px;
  line-height: 1;
  padding: 0 4px;
  cursor: pointer;
}

.dashboard-due-search-clear:hover {
  color: #475569;
}

.supplier-aging-kpi-strip {
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  gap: 0.65rem;
  padding: 0.9rem 1.25rem;
  background: #f8fafc;
  border-bottom: 1px solid #e2e8f0;
}

@media (max-width: 1199px) {
  .supplier-aging-kpi-strip {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 575px) {
  .supplier-aging-kpi-strip {
    grid-template-columns: 1fr;
  }
}

.sa-kpi-pill {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  text-align: left;
  padding: 0.7rem 0.9rem;
  border-radius: 10px;
  border: 1.5px solid #e2e8f0;
  background: #ffffff;
  cursor: pointer;
  transition: all 0.2s ease;
}

.sa-kpi-pill:hover {
  border-color: #94a3b8;
  transform: translateY(-1px);
}

.sa-kpi-pill .sa-kpi-label {
  font-size: 0.74rem;
  font-weight: 600;
  color: #64748b;
}

.sa-kpi-pill .sa-kpi-amount {
  font-size: 1.05rem;
  font-weight: 700;
  color: #0f172a;
  margin-top: 0.15rem;
}

.sa-kpi-pill .sa-kpi-meta {
  font-size: 0.72rem;
  color: #94a3b8;
}

.sa-kpi-pill--today.active {
  border-color: #f59e0b;
  background: #fffbeb;
}
.sa-kpi-pill--today .sa-kpi-amount { color: #b45309; }

.sa-kpi-pill--urgent.active {
  border-color: #7c3aed;
  background: #f5f3ff;
}
.sa-kpi-pill--urgent .sa-kpi-amount { color: #6d28d9; }

.sa-kpi-pill--overdue.active {
  border-color: #ef4444;
  background: #fef2f2;
}
.sa-kpi-pill--overdue .sa-kpi-amount { color: #b91c1c; }

.sa-kpi-pill--upcoming.active {
  border-color: #0284c7;
  background: #f0f9ff;
}
.sa-kpi-pill--upcoming .sa-kpi-amount { color: #0369a1; }

.sa-kpi-pill--all.active {
  border-color: #475569;
  background: #f1f5f9;
}

.supplier-aging-table-wrap {
  max-height: 540px;
}

.sa-company-row {
  cursor: pointer;
}

.sa-company-row--today td {
  background: #fffbeb !important;
}

.sa-company-row--expanded td {
  border-bottom-color: transparent;
}

.sa-detail-row td {
  background: #f8fafc !important;
}

.sa-detail-box {
  padding: 0.75rem 1.25rem 1rem 2.75rem;
  background: #f8fafc;
  border-bottom: 1px solid #cbd5e1;
}

.sa-subtable {
  background: #ffffff;
  font-size: 0.8rem;
}

.sa-subtable thead th {
  background: #eef2f7 !important;
  color: #334155 !important;
  font-size: 0.73rem;
  position: static !important;
}

.sa-inv-today td {
  background: #fffdf2;
}

.sa-inv-overdue td {
  background: #fff7f7;
}

.sa-footer-row td {
  background: #f1f5f9 !important;
  color: #0f172a !important;
  border-top: 2px solid #cbd5e1;
}

.chart-card-legend {
  display: flex;
  gap: 1rem;
  flex-wrap: wrap;
}

.legend-item {
  display: flex;
  align-items: center;
  font-size: 0.875rem;
  color: #6b7280;
}

.legend-dot {
  width: 12px;
  height: 12px;
  border-radius: 50%;
  margin-right: 0.5rem;
}

.sales-dot {
  background: #8B5CF6;
}

.purchases-dot {
  background: #DDD6FE;
}

.sent-dot {
  background: #EF4444;
}

.received-dot {
  background: #10B981;
}

.chart-card-body {
  padding: 1.5rem;
  height: 400px;
  flex-shrink: 0;
  min-height: 400px;
}

/* Table Cards */
.table-card {
  background: white;
  border-radius: 12px;
  box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
  overflow: hidden;
  transition: all 0.3s ease;
}

.table-card:hover {
  box-shadow: 0 8px 16px rgba(0, 0, 0, 0.1);
}

.table-card-header {
  padding: 1.5rem;
  border-bottom: 1px solid #e0e6ed;
  display: flex;
  justify-content: space-between;
  align-items: center;
}

.table-card-title {
  font-size: 1.125rem;
  font-weight: 600;
  color: #1f2937;
  margin: 0;
}

.table-card-link {
  color: #8B5CF6;
  font-size: 0.875rem;
  text-decoration: none;
  font-weight: 500;
  display: inline-flex;
  align-items: center;
  transition: all 0.3s ease;
}

.table-card-link:hover {
  color: #6D28D9;
  text-decoration: none;
}

.table-card-link i {
  margin-left: 0.25rem;
  transition: transform 0.3s ease;
}

.table-card-link:hover i {
  transform: translateX(4px);
}

.table-card-body {
  padding: 1rem;
}

/* Removed dashboard-scoped table overrides; all vue-good-table styles are global */

/* Modern Table Styles */
.modern-table {
  font-size: 0.875rem;
  width: 100%;
  border-collapse: separate;
  border-spacing: 0;
  background: #ffffff;
  border: 1px solid #dee2e6; /* align with Bootstrap table border */
  border-radius: 8px;
  overflow: hidden;
}

.modern-table thead th,
.modern-table.vgt-table thead th {
  background: #f8f9fa !important; /* Bootstrap-like header background */
  color: #212529; /* Bootstrap text color */
  font-weight: 600;
  text-transform: none;
  font-size: 0.8125rem;
  letter-spacing: 0.01em;
  padding: 0.75rem 1rem !important; /* align cell size with demo */
  border-bottom: 2px solid #dee2e6 !important; /* thicker header divider */
}

.modern-table tbody td,
.modern-table.vgt-table tbody td {
  padding: 0.75rem 1rem;
  border-bottom: 1px solid #e9ecef; /* Bootstrap-ish row divider */
  vertical-align: middle;
}

.modern-table tbody tr:nth-child(even) {
  background: #fcfcfd;
}

.modern-table tbody tr:hover {
  background: #f8f9fa; /* match demo hover feel */
}

/* Stock Alert Table Styles - Clean & Minimal */
.stock-alert-table {
  font-size: 0.875rem;
  width: 100%;
  border-collapse: separate;
  border-spacing: 0;
  background: #ffffff;
  border: 1px solid #e5e7eb !important;
  border-radius: 8px;
  overflow: hidden;
}

.stock-alert-table thead {
  background: #f9fafb !important;
}

.stock-alert-table thead th {
  background: #f9fafb !important;
  color: #374151 !important;
  font-weight: 600 !important;
  text-transform: none;
  font-size: 0.8125rem !important;
  letter-spacing: 0.01em;
  padding: 0.75rem 1rem !important;
  border-bottom: 1px solid #e5e7eb !important;
}

.stock-alert-table tbody td {
  padding: 0.75rem 1rem;
  border-bottom: 1px solid #f3f4f6;
  vertical-align: middle;
  background: #ffffff;
  transition: background-color 0.2s ease;
}

.stock-alert-table tbody tr:nth-child(even) {
  background: #fcfcfd;
}

.stock-alert-table tbody tr {
  transition: background-color 0.2s ease;
}

.stock-alert-table tbody tr:hover {
  background: #f9fafb;
}

.stock-alert-table tbody tr:last-child td {
  border-bottom: none;
}

.stock-alert-badge {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 0.375rem 0.75rem;
  background: #fee2e2;
  color: #991b1b;
  font-weight: 600;
  font-size: 0.875rem;
  border-radius: 6px;
  border: 1px solid #fecaca;
  transition: all 0.2s ease;
}

.stock-alert-badge:hover {
  background: #fecaca;
  border-color: #fca5a5;
}

/* Badges */
.badge {
  padding: 0.375rem 0.75rem;
  border-radius: 6px;
  font-weight: 500;
  font-size: 0.75rem;
}

.badge-success {
  background: #d1fae5;
  color: #065f46;
}

.badge-info {
  background: #dbeafe;
  color: #1e40af;
}

.badge-warning {
  background: #fef3c7;
  color: #92400e;
}

.badge-primary {
  background: #e0e7ff;
  color: #3730a3;
}

.badge-danger {
  background: #fee2e2;
  color: #991b1b;
}

/* Welcome Card */
.welcome-card {
  text-align: center;
  padding: 4rem 2rem;
  background: white;
  border-radius: 12px;
  box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
}

.welcome-icon {
  width: 80px;
  height: 80px;
  background: linear-gradient(135deg, #8B5CF6 0%, #A78BFA 100%);
  border-radius: 50%;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 2rem;
  color: white;
  margin-bottom: 1.5rem;
}

.welcome-card h3 {
  color: #1f2937;
  font-weight: 600;
  margin-bottom: 0.5rem;
}

/* Date Range Picker - Style form-control */
.date-range-filter >>> .form-control.reportrange-text {
  background: #764ba200 !important;
  color: white !important;
  border: none !important;
  padding: 0 !important;
}

/* Date Range Picker Dropdown (ensure it appears above header and text is readable) */
.date-range-filter >>> .daterangepicker {
  z-index: 2055 !important;
  color: #111827 !important; /* dark text for good contrast on white background */
}

/* Responsive - Tablet */
@media (max-width: 1024px) and (min-width: 769px) {
  .warehouse-filter,
  .date-range-filter {
    min-width: auto;
    max-width: 100%;
    width: 100%;
    flex: 1 1 auto;
  }

  .dashboard-period-filter {
    width: 100%;
  }

  .dashboard-period-btn {
    flex: 1;
  }
}

/* Responsive - Mobile (< md / 768px breakpoint) */
@media (max-width: 767px) {
  .dashboard-header {
    text-align: center;
  }

  .dashboard-header-filters {
    flex-direction: column;
    align-items: stretch !important;
    gap: 0.75rem !important;
    margin-top: 1rem;
  }

  .warehouse-filter,
  .date-range-filter {
    min-width: auto;
    max-width: 100%;
    width: 100%;
    margin-left: 0;
  }

  .dashboard-period-filter {
    width: 100%;
  }

  .dashboard-period-btn {
    flex: 1;
  }

  .stat-card {
    flex-direction: column;
    text-align: center;
  }

  .stat-card-icon {
    margin-right: 0;
    margin-bottom: 1rem;
  }

  .info-card-header {
    padding: 1.25rem;
  }

  .info-card-body {
    padding: 1.25rem;
  }

  .info-card-item {
    margin-bottom: 1.25rem;
  }

  .stock-value-item {
    padding: 0.875rem 0;
  }

  .chart-card-header,
  .table-card-header {
    flex-direction: column;
    align-items: flex-start;
    gap: 1rem;
  }

  .quick-wrap {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
  }

  .quick-wrap .btn {
    flex: 1;
    min-width: auto;
  }
}

/* Date Range Picker - Responsive Styles */
@media (max-width: 767px) {
  .date-range-filter >>> .daterangepicker {
    left: 12px !important;
    right: 12px !important;
    width: calc(100% - 24px) !important;
    max-width: calc(100vw - 24px) !important;
  }

  .date-range-filter >>> .daterangepicker .calendars-container {
    display: flex !important;
    flex-direction: column !important;
  }

  .date-range-filter >>> .daterangepicker .drp-calendar {
    float: none !important;
    width: 100% !important;
    padding: 10px !important;
  }

  .date-range-filter >>> .daterangepicker .drp-calendar.right {
    display: none !important;
  }

  .date-range-filter >>> .daterangepicker .ranges {
    float: none !important;
    width: 100% !important;
    margin: 10px 0 0 0 !important;
    border-top: 1px solid #e5e7eb !important;
    padding-top: 10px !important;
  }

  .date-range-filter >>> .daterangepicker .ranges ul {
    width: 100% !important;
  }

  .date-range-filter >>> .daterangepicker .ranges li {
    width: 100% !important;
    margin-bottom: 5px !important;
    text-align: center !important;
  }

  .date-range-filter >>> .daterangepicker .calendar-table {
    width: 100% !important;
  }

  .date-range-filter >>> .daterangepicker .calendar-table th,
  .date-range-filter >>> .daterangepicker .calendar-table td {
    padding: 6px !important;
    font-size: 0.875rem !important;
  }

  .date-range-filter >>> .daterangepicker .drp-buttons {
    display: flex !important;
    flex-direction: column !important;
    gap: 8px !important;
    padding: 10px !important;
  }

  .date-range-filter >>> .daterangepicker .drp-buttons .btn {
    width: 100% !important;
    margin: 0 !important;
  }
}

@media (max-width: 576px) {
  .date-range-filter >>> .daterangepicker {
    left: 8px !important;
    right: 8px !important;
    width: calc(100% - 16px) !important;
    max-width: calc(100vw - 16px) !important;
  }

  .date-range-filter >>> .daterangepicker .calendar-table th,
  .date-range-filter >>> .daterangepicker .calendar-table td {
    padding: 4px !important;
    font-size: 0.75rem !important;
  }

  .date-range-filter >>> .daterangepicker .drp-calendar {
    padding: 8px !important;
  }
}

/* ------------------------------------------------------------------ */
/* Mobile app-style shell (only when viewport ≤767px, this page root) */
/* ------------------------------------------------------------------ */
.dashboard-page-root .dashboard-mobile-only {
  display: none;
}

@media (max-width: 767px) {
  .dashboard-page-root {
    padding-bottom: calc(5.35rem + env(safe-area-inset-bottom, 0px));
  }

  @keyframes dashboard-mobile-fade-in {
    from {
      opacity: 0;
      transform: translateY(6px);
    }
    to {
      opacity: 1;
      transform: translateY(0);
    }
  }

  .dashboard-page-root .dashboard-mobile-only.mobile-quick-modules {
    display: block;
    margin-bottom: 1.75rem;
    padding-bottom: 0.35rem;
    animation: dashboard-mobile-fade-in 0.38s ease-out both;
  }

  /* Extra separation between quick grid and the stats rows below */
  .dashboard-page-root .mobile-quick-modules + .row {
    margin-top: 0.5rem;
  }

  .dashboard-page-root .mobile-module-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.6rem;
    width: 100%;
  }

  /* Single tile on last row (e.g. Reports): avoid a tiny cell / clipping; center a full-width chip */
  .dashboard-page-root
    .mobile-module-grid
    .mobile-module-tile:last-child:nth-child(3n + 1) {
    grid-column: 1 / -1;
    justify-self: center;
    width: 100%;
    max-width: 13rem;
    flex-direction: row;
    flex-wrap: nowrap;
    align-items: center;
    justify-content: center;
    gap: 0.65rem;
    min-height: 3.5rem;
    padding: 0.65rem 1rem;
  }

  .dashboard-page-root
    .mobile-module-grid
    .mobile-module-tile:last-child:nth-child(3n + 1)
    .mobile-module-label {
    display: block;
    -webkit-line-clamp: unset;
    -webkit-box-orient: unset;
    overflow: visible;
    text-overflow: unset;
    white-space: nowrap;
  }

  .dashboard-page-root .mobile-module-tile {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    gap: 0.45rem;
    padding: 0.8rem 0.3rem;
    border-radius: 16px;
    background: #ffffff;
    box-shadow: 0 2px 14px rgba(15, 23, 42, 0.07);
    color: #1e293b;
    text-decoration: none !important;
    border: 1px solid rgba(15, 23, 42, 0.05);
    transition: transform 0.2s ease, box-shadow 0.2s ease;
    min-height: 5.25rem;
    -webkit-tap-highlight-color: transparent;
  }

  .dashboard-page-root .mobile-module-tile:active {
    transform: scale(0.97);
    box-shadow: 0 1px 8px rgba(15, 23, 42, 0.08);
  }

  .dashboard-page-root .mobile-module-icon {
    width: 44px;
    height: 44px;
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.3rem;
    color: #fff;
  }

  .dashboard-page-root .mobile-module-icon > .lucide-icon {
    width: 1.5rem;
    height: 1.5rem;
    color: #fff;
  }

  .dashboard-page-root .mobile-module-label {
    font-size: 0.7rem;
    font-weight: 600;
    line-height: 1.2;
    max-width: 100%;
    padding: 0 0.15rem;
    overflow: hidden;
    text-overflow: ellipsis;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
  }

  .dashboard-page-root .tone-purple {
    background: linear-gradient(135deg, #7c3aed 0%, #a78bfa 100%);
  }
  .dashboard-page-root .tone-violet {
    background: linear-gradient(135deg, #6366f1 0%, #818cf8 100%);
  }
  .dashboard-page-root .tone-teal {
    background: linear-gradient(135deg, #0d9488 0%, #2dd4bf 100%);
  }
  .dashboard-page-root .tone-green {
    background: linear-gradient(135deg, #059669 0%, #34d399 100%);
  }
  .dashboard-page-root .tone-blue {
    background: linear-gradient(135deg, #2563eb 0%, #60a5fa 100%);
  }
  .dashboard-page-root .tone-amber {
    background: linear-gradient(135deg, #d97706 0%, #fbbf24 100%);
  }
  .dashboard-page-root .tone-orange {
    background: linear-gradient(135deg, #ea580c 0%, #fb923c 50%, #fdba74 100%);
  }
  .dashboard-page-root .tone-slate {
    background: linear-gradient(135deg, #475569 0%, #94a3b8 100%);
  }
  .dashboard-page-root .tone-rose {
    background: linear-gradient(135deg, #e11d48 0%, #fb7185 100%);
  }
  .dashboard-page-root .tone-cyan {
    background: linear-gradient(135deg, #0891b2 0%, #22d3ee 100%);
  }
  .dashboard-page-root .tone-emerald {
    background: linear-gradient(135deg, #047857 0%, #34d399 100%);
  }

  .dashboard-page-root .mobile-tabbar {
    display: flex;
    position: fixed;
    left: 0;
    right: 0;
    bottom: 0;
    /* Below vertical sidebar mobile layer (z-index 90) so drawer stacks above tab bar */
    z-index: 85;
    justify-content: space-around;
    align-items: stretch;
    padding: 0.3rem 0.2rem calc(0.35rem + env(safe-area-inset-bottom, 0px));
    background: rgba(255, 255, 255, 0.94);
    backdrop-filter: blur(14px);
    -webkit-backdrop-filter: blur(14px);
    border-top: 1px solid rgba(15, 23, 42, 0.08);
    box-shadow: 0 -6px 28px rgba(15, 23, 42, 0.1);
    animation: dashboard-mobile-fade-in 0.4s ease-out 0.05s both;
  }

  .dashboard-page-root .mobile-tabbar__item {
    flex: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.1rem;
    font-size: 0.625rem;
    font-weight: 600;
    color: #64748b;
    text-decoration: none !important;
    padding: 0.2rem;
    min-width: 0;
    max-width: 100%;
    transition: color 0.2s ease, transform 0.15s ease;
    -webkit-tap-highlight-color: transparent;
  }

  .dashboard-page-root .mobile-tabbar__item i {
    font-size: 1.28rem;
    line-height: 1;
    flex-shrink: 0;
  }

  .dashboard-page-root .mobile-tabbar__item > .lucide-icon {
    width: 1.4rem;
    height: 1.4rem;
  }

  .dashboard-page-root .mobile-tabbar__label {
    display: block;
    width: 100%;
    max-width: 100%;
    text-align: center;
    line-height: 1.15;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .dashboard-page-root .mobile-tabbar__item--active {
    color: #6d28d9;
  }

  .dashboard-page-root .mobile-tabbar__item--active i {
    color: #6d28d9;
  }

  .dashboard-page-root .mobile-tabbar__item:active {
    transform: scale(0.94);
  }

  .dashboard-page-root .dashboard-header {
    border-radius: 0 0 22px 22px;
    padding: 1.2rem 1rem 1rem;
    margin-bottom: 0.75rem !important;
    box-shadow: 0 8px 32px rgba(102, 126, 234, 0.35);
  }

  .dashboard-page-root .dashboard-header-titles h2 {
    font-size: 1.35rem;
  }

  .dashboard-page-root .dashboard-header-filters-col {
    text-align: left !important;
  }

  /* Stat cards — mobile KPI tiles (dashboard only; desktop layout unchanged ≥768px) */
  .dashboard-page-root.dashboard-static .stat-card {
    min-height: 0;
  }

  /* Two columns on mobile; desktop stays Bootstrap row (≥768px) */
  .dashboard-page-root .dashboard-mobile-stat-grid.row {
    display: grid !important;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    column-gap: 0.65rem;
    row-gap: 0.7rem;
    margin-left: 0 !important;
    margin-right: 0 !important;
  }

  .dashboard-page-root .dashboard-mobile-stat-grid.row > [class*="col"] {
    flex: none !important;
    width: auto !important;
    max-width: none !important;
    padding-left: 0 !important;
    padding-right: 0 !important;
    margin-bottom: 0 !important;
  }

  .dashboard-page-root .stat-card {
    flex-direction: column;
    align-items: flex-start;
    justify-content: flex-start;
    text-align: left;
    padding: 1rem 0.85rem 0.9rem;
    border-radius: 20px;
    border: 1px solid rgba(15, 23, 42, 0.07);
    background: linear-gradient(165deg, #ffffff 0%, #f8fafc 45%, #ffffff 100%);
    box-shadow:
      0 2px 8px rgba(15, 23, 42, 0.04),
      0 12px 32px rgba(15, 23, 42, 0.06),
      inset 0 1px 0 rgba(255, 255, 255, 0.85);
    min-height: 0;
    height: 100%;
    transition: transform 0.2s ease, box-shadow 0.2s ease;
    -webkit-tap-highlight-color: transparent;
  }

  /* Distinct soft tints per metric (mobile) */
  .dashboard-page-root .stat-card.sales-card {
    background: linear-gradient(155deg, rgba(139, 92, 246, 0.14) 0%, rgba(255, 255, 255, 0.92) 42%, #faf5ff 100%);
    border-color: rgba(139, 92, 246, 0.18);
    box-shadow:
      0 2px 10px rgba(139, 92, 246, 0.08),
      0 14px 36px rgba(15, 23, 42, 0.05),
      inset 0 1px 0 rgba(255, 255, 255, 0.9);
  }

  .dashboard-page-root .stat-card.purchases-card {
    background: linear-gradient(155deg, rgba(16, 185, 129, 0.13) 0%, rgba(255, 255, 255, 0.94) 40%, #ecfdf5 100%);
    border-color: rgba(16, 185, 129, 0.17);
    box-shadow:
      0 2px 10px rgba(16, 185, 129, 0.07),
      0 14px 36px rgba(15, 23, 42, 0.05),
      inset 0 1px 0 rgba(255, 255, 255, 0.9);
  }

  .dashboard-page-root .stat-card.returns-card {
    background: linear-gradient(155deg, rgba(245, 158, 11, 0.14) 0%, rgba(255, 255, 255, 0.93) 40%, #fffbeb 100%);
    border-color: rgba(245, 158, 11, 0.2);
    box-shadow:
      0 2px 10px rgba(245, 158, 11, 0.08),
      0 14px 36px rgba(15, 23, 42, 0.05),
      inset 0 1px 0 rgba(255, 255, 255, 0.9);
  }

  .dashboard-page-root .stat-card.revenue-card {
    background: linear-gradient(155deg, rgba(239, 68, 68, 0.11) 0%, rgba(255, 255, 255, 0.94) 40%, #fef2f2 100%);
    border-color: rgba(239, 68, 68, 0.16);
    box-shadow:
      0 2px 10px rgba(239, 68, 68, 0.06),
      0 14px 36px rgba(15, 23, 42, 0.05),
      inset 0 1px 0 rgba(255, 255, 255, 0.9);
  }

  .dashboard-page-root .stat-card.sales-due-card {
    background: linear-gradient(155deg, rgba(14, 165, 233, 0.13) 0%, rgba(255, 255, 255, 0.94) 40%, #f0f9ff 100%);
    border-color: rgba(14, 165, 233, 0.18);
    box-shadow:
      0 2px 10px rgba(14, 165, 233, 0.07),
      0 14px 36px rgba(15, 23, 42, 0.05),
      inset 0 1px 0 rgba(255, 255, 255, 0.9);
  }

  .dashboard-page-root .stat-card.purchase-due-card {
    background: linear-gradient(155deg, rgba(249, 115, 22, 0.13) 0%, rgba(255, 255, 255, 0.93) 40%, #fff7ed 100%);
    border-color: rgba(249, 115, 22, 0.18);
    box-shadow:
      0 2px 10px rgba(249, 115, 22, 0.07),
      0 14px 36px rgba(15, 23, 42, 0.05),
      inset 0 1px 0 rgba(255, 255, 255, 0.9);
  }

  .dashboard-page-root .stat-card.invoices-card {
    background: linear-gradient(155deg, rgba(168, 85, 247, 0.12) 0%, rgba(255, 255, 255, 0.94) 40%, #faf5ff 100%);
    border-color: rgba(168, 85, 247, 0.16);
    box-shadow:
      0 2px 10px rgba(168, 85, 247, 0.07),
      0 14px 36px rgba(15, 23, 42, 0.05),
      inset 0 1px 0 rgba(255, 255, 255, 0.9);
  }

  .dashboard-page-root .stat-card.profit-card {
    background: linear-gradient(155deg, rgba(22, 163, 74, 0.13) 0%, rgba(255, 255, 255, 0.94) 40%, #f0fdf4 100%);
    border-color: rgba(22, 163, 74, 0.17);
    box-shadow:
      0 2px 10px rgba(22, 163, 74, 0.07),
      0 14px 36px rgba(15, 23, 42, 0.05),
      inset 0 1px 0 rgba(255, 255, 255, 0.9);
  }

  .dashboard-page-root .stat-card:hover {
    transform: none;
    box-shadow:
      0 4px 12px rgba(15, 23, 42, 0.06),
      0 16px 40px rgba(15, 23, 42, 0.07),
      inset 0 1px 0 rgba(255, 255, 255, 0.9);
  }

  .dashboard-page-root .stat-card:active {
    transform: scale(0.985);
  }

  .dashboard-page-root .stat-card-icon {
    width: 44px;
    height: 44px;
    margin: 0 0 0.75rem 0 !important;
    font-size: 1.2rem;
    border-radius: 13px;
    flex-shrink: 0;
    box-shadow: 0 6px 18px rgba(15, 23, 42, 0.15);
  }

  .dashboard-page-root .stat-card-content {
    display: flex;
    flex-direction: column;
    align-items: stretch;
    width: 100%;
    min-width: 0;
    flex: 1;
  }

  .dashboard-page-root .stat-card-label {
    font-size: 0.65rem;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: #64748b;
    margin: 0 0 0.35rem 0 !important;
    font-weight: 600;
    line-height: 1.25;
  }

  .dashboard-page-root .stat-card-value {
    font-size: clamp(0.8125rem, 3.2vw, 1.0625rem);
    font-weight: 800;
    color: #0f172a;
    margin: 0 0 0.85rem 0 !important;
    line-height: 1.2;
    letter-spacing: -0.03em;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    width: 100%;
  }

  .dashboard-page-root .stat-card-link {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    align-self: stretch;
    width: 100%;
    margin: 0 !important;
    padding: 0.4rem 0.5rem;
    font-size: 0.625rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    text-decoration: none !important;
    white-space: nowrap;
    border-radius: 11px;
    transition: background 0.2s ease, color 0.2s ease, border-color 0.2s ease;
  }

  .dashboard-page-root .sales-card .stat-card-link {
    color: #5b21b6 !important;
    background: rgba(139, 92, 246, 0.12);
    border: 1px solid rgba(139, 92, 246, 0.22);
  }
  .dashboard-page-root .purchases-card .stat-card-link {
    color: #047857 !important;
    background: rgba(16, 185, 129, 0.12);
    border: 1px solid rgba(16, 185, 129, 0.22);
  }
  .dashboard-page-root .returns-card .stat-card-link {
    color: #b45309 !important;
    background: rgba(245, 158, 11, 0.14);
    border: 1px solid rgba(245, 158, 11, 0.25);
  }
  .dashboard-page-root .revenue-card .stat-card-link {
    color: #b91c1c !important;
    background: rgba(239, 68, 68, 0.1);
    border: 1px solid rgba(239, 68, 68, 0.2);
  }
  .dashboard-page-root .sales-due-card .stat-card-link {
    color: #0369a1 !important;
    background: rgba(14, 165, 233, 0.12);
    border: 1px solid rgba(14, 165, 233, 0.22);
  }
  .dashboard-page-root .purchase-due-card .stat-card-link {
    color: #c2410c !important;
    background: rgba(249, 115, 22, 0.12);
    border: 1px solid rgba(249, 115, 22, 0.22);
  }
  .dashboard-page-root .invoices-card .stat-card-link {
    color: #6d28d9 !important;
    background: rgba(168, 85, 247, 0.12);
    border: 1px solid rgba(168, 85, 247, 0.22);
  }
  .dashboard-page-root .profit-card .stat-card-link {
    color: #15803d !important;
    background: rgba(22, 163, 74, 0.12);
    border: 1px solid rgba(22, 163, 74, 0.22);
  }

  .dashboard-page-root .stat-card-link:hover {
    filter: brightness(0.97);
  }

  .dashboard-page-root .chart-card,
  .dashboard-page-root .info-card,
  .dashboard-page-root .table-card {
    border-radius: 16px;
    box-shadow: 0 2px 14px rgba(15, 23, 42, 0.06);
  }

  .dashboard-page-root .chart-card-body {
    height: auto !important;
    min-height: 220px !important;
    padding: 0.85rem !important;
  }

  .dashboard-page-root .table-card-body {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    padding: 0.65rem !important;
  }

  .dashboard-page-root .info-card-header,
  .dashboard-page-root .chart-card-header,
  .dashboard-page-root .table-card-header {
    padding: 1rem 1rem !important;
  }
}

.ripple-touch {
  cursor: pointer;
}
</style>
