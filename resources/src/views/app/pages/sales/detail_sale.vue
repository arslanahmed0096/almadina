<template>
  <div class="main-content">
    <breadcumb class="no-print" :page="$t('SaleDetail')" :folder="$t('Sales')"/>
    <div v-if="isLoading" class="loading_page spinner spinner-primary mr-3 no-print"></div>

    <b-card v-if="!isLoading" class="print-card">
      <b-row class="no-print">
        <b-col md="12" class="mb-4">
          <div class="action-buttons-wrapper">
            <!-- Navigation Actions Group -->
            <div class="button-group navigation-actions">
              <router-link
                :to="{ name: 'index_sales' }"
                class="action-btn btn-back"
                title="Back"
              >
                <lucide-icon name="chevron-left" />
                <span>{{$t('Back')}}</span>
              </router-link>
            </div>

            <!-- Primary Actions Group -->
            <div class="button-group primary-actions">
              <router-link
                v-if="canEditSale"
                title="Edit"
                class="action-btn btn-edit"
                :to="{ name:'edit_sale', params: { id: $route.params.id } }"
              >
                <lucide-icon name="pencil" />
                <span>{{ currentUserPermissions && currentUserPermissions.includes('Sales_edit') ? $t('EditSale') : 'Edit Order Sale' }}</span>
              </router-link>

              <button
                v-if="currentUserPermissions && currentUserPermissions.includes('Sales_delete') && sale.sale_has_return == 'no'"
                @click="Delete_Sale()"
                class="action-btn btn-delete"
                title="Delete"
              >
                <lucide-icon name="x" />
                <span>{{$t('Del')}}</span>
              </button>
            </div>

            <!-- Communication Actions Group -->
            <div class="button-group communication-actions">
              <button @click="Send_Email()" class="action-btn btn-email" title="Send Email">
                <lucide-icon name="mail" />
                <span>{{$t('Email')}}</span>
              </button>
              <button @click="Sale_SMS()" class="action-btn btn-sms" title="Send SMS">
                <lucide-icon name="message-square" />
                <span>SMS</span>
              </button>
            </div>

            <!-- Export & Print Actions Group -->
            <div class="button-group export-actions">
              <button @click="Sale_PDF()" class="action-btn btn-pdf" title="Download PDF">
                <lucide-icon name="file-text" />
                <span>PDF</span>
              </button>
              <button @click="print()" class="action-btn btn-print" title="Print">
                <lucide-icon name="receipt" />
                <span>{{$t('print')}}</span>
              </button>
            </div>

            <!-- Return & Exchange Actions Group -->
            <div
              class="button-group return-exchange-actions"
              v-if="currentUserPermissions && currentUserPermissions.includes('Sale_Returns_add') && (sale.sale_has_return == 'yes' || sale.statut == 'completed' || sale.has_delivered_items)"
            >
              <router-link
                v-if="sale.sale_has_return == 'no' && (sale.statut == 'completed' || sale.has_delivered_items)"
                title="Return Sale"
                class="action-btn btn-return"
                :to="{ name: 'sale_return', params: { id: $route.params.id } }"
              >
                <lucide-icon name="arrow-left" />
                <span>Return Sale</span>
              </router-link>

              <router-link
                v-else-if="sale.sale_has_return == 'yes' && sale.salereturn_id"
                title="Return Sale"
                class="action-btn btn-return"
                :to="'/app/sale_return/edit/' + sale.salereturn_id + '/' + $route.params.id"
              >
                <lucide-icon name="arrow-left" />
                <span>Return Sale</span>
              </router-link>

              <router-link
                v-if="currentUserPermissions.includes('Sales_add') && sale.sale_has_return == 'no' && (sale.statut == 'completed' || sale.has_delivered_items)"
                title="Exchange Product"
                class="action-btn btn-exchange"
                :to="{ name: 'sale_return', params: { id: $route.params.id }, query: { exchange: 1 } }"
              >
                <lucide-icon name="refresh-cw" />
                <span>Exchange Product</span>
              </router-link>
            </div>
          </div>
        </b-col>
      </b-row>
      <div class="invoice" id="print_Invoice">
        <div class="invoice-print">
          <!-- Header Section -->
          <table class="invoice-header-table">
            <tr>
              <td class="invoice-logo-cell">
                <img
                  v-if="company.logo"
                  :src="'/images/' + company.logo"
                  alt="Logo"
                  class="invoice-logo"
                  :style="{
                    maxWidth: (company.invoice_logo_width || 180) + 'px',
                    maxHeight: (company.invoice_logo_height || 60) + 'px'
                  }"
                />
              </td>
              <td class="invoice-title-cell">
                <div class="invoice-main-title">SALES INVOICE</div>
                <div class="invoice-ref-badge">{{sale.Ref}}</div>
                <table class="invoice-meta-table">
                  <tr>
                    <td class="invoice-meta-label">Date:</td>
                    <td class="invoice-meta-value">{{formatDisplayDate(sale.date)}}</td>
                  </tr>
                  <tr>
                    <td class="invoice-meta-label">Invoice #:</td>
                    <td class="invoice-meta-value">{{sale.Ref}}</td>
                  </tr>
                  <tr>
                    <td class="invoice-meta-label">Status:</td>
                    <td class="invoice-meta-value">
                      <span :class="getStatusBadgeClass(sale.statut)">{{sale.statut}}</span>
                    </td>
                  </tr>
                  <tr>
                    <td class="invoice-meta-label">Payment:</td>
                    <td class="invoice-meta-value">
                      <span :class="getPaymentBadgeClass(sale.payment_status)">{{sale.payment_status}}</span>
                    </td>
                  </tr>
                  <tr v-if="sale.credit_days">
                    <td class="invoice-meta-label">Credit Terms:</td>
                    <td class="invoice-meta-value">{{ sale.credit_days }} days · {{ sale.credit_due_date }}</td>
                  </tr>
                  <tr v-if="sale.credit_days">
                    <td class="invoice-meta-label">Credit Status:</td>
                    <td class="invoice-meta-value">
                      <span :class="getCreditBadgeClass(sale.credit_status)">{{ sale.credit_status }}</span>
                    </td>
                  </tr>
                  <tr v-if="sale.sales_agent_name">
                    <td class="invoice-meta-label">{{ $t('SalesAgent') }}:</td>
                    <td class="invoice-meta-value">
                      <strong>{{ sale.sales_agent_name }}</strong>
                      <span v-if="sale.sales_agent_phone"> ({{ sale.sales_agent_phone }})</span>
                    </td>
                  </tr>
                </table>
              </td>
            </tr>
          </table>

          <!-- Divider -->
          <div class="invoice-divider"></div>

          <!-- Bill To / From Section -->
          <table class="invoice-billto-table">
            <tr>
              <td class="invoice-billto-cell">
                <div class="invoice-box">
                  <div class="invoice-box-header">BILL TO</div>
                  <div class="invoice-box-content">
                    <div class="invoice-box-name">{{sale.client_name}}</div>
                    <div class="invoice-box-details">
                      <div><strong>Phone:</strong> {{sale.client_phone}}</div>
                      <div><strong>Email:</strong> {{sale.client_email}}</div>
                      <div><strong>Address:</strong> {{sale.client_adr}}</div>
                      <div v-if="sale.client_tax"><strong>Tax #:</strong> {{sale.client_tax}}</div>
                    </div>
                  </div>
                </div>
              </td>
              <td class="invoice-spacer-cell"></td>
              <td class="invoice-billto-cell">
                <div class="invoice-box">
                  <div class="invoice-box-header">FROM</div>
                  <div class="invoice-box-content">
                    <div class="invoice-box-name">{{company.CompanyName}}</div>
                    <div class="invoice-box-details">
                      <div><strong>Phone:</strong> {{company.CompanyPhone}}</div>
                      <div><strong>Email:</strong> {{company.email}}</div>
                      <div><strong>Address:</strong> {{company.CompanyAdress}}</div>
                    </div>
                  </div>
                </div>
              </td>
            </tr>
          </table>

          <!-- Products Table - Desktop View -->
          <table class="invoice-products-table invoice-products-desktop">
            <thead>
              <tr class="invoice-products-header">
                <th class="invoice-products-th-left">PRODUCT</th>
                <th class="invoice-products-th-right">PRICE</th>
                <th class="invoice-products-th-right">QTY</th>
                <th class="invoice-products-th-right">DISC</th>
                <th class="invoice-products-th-right">TAX</th>
                <th class="invoice-products-th-right">TOTAL</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(detail, index) in details" :key="index" :class="{'invoice-products-row-even': index % 2 === 1}">
                <td class="invoice-product-name-cell">
                  <div class="invoice-product-name">
                    {{detail.name}}
                    <b-badge v-if="detail.shipment_status === 'shipped'" variant="success" class="ml-1">Shipped</b-badge>
                    <b-badge v-else-if="detail.shipment_status === 'partial'" variant="warning" class="ml-1">Partially shipped</b-badge>
                  </div>
                  <div class="invoice-product-code">Code: {{detail.code}}</div>
                  <div v-if="detail.is_imei && detail.imei_number !== null" class="invoice-product-imei">SN: {{detail.imei_number}}</div>
                  <div v-if="detail.is_batch_tracked && (detail.batches || []).length > 0" class="invoice-product-batches">
                    <div class="invoice-product-batches-title">{{ $t('Batches') || 'Batches' }}</div>
                    <div class="invoice-product-batch-chips">
                      <span v-for="(b, bIdx) in detail.batches" :key="'b-' + index + '-' + bIdx" class="invoice-product-batch-chip">
                        <strong>{{ b.batch_no }}</strong>
                        <span v-if="b.expiry_date" :style="expiry_pill_style(b.expiry_date)">{{ b.expiry_date }}</span>
                        <span class="invoice-product-batch-qty">× {{ formatNumber(Number(b.qty) || 0, 2) }}</span>
                      </span>
                    </div>
                  </div>
                </td>
                <td class="invoice-product-price-cell">{{ formatPriceDisplay(detail.price, 2) }}</td>
                <td class="invoice-product-price-cell">{{formatNumber(detail.quantity,2)}} {{detail.unit_sale}}</td>
                <td class="invoice-product-discount-cell">{{ formatPriceDisplay(detail.DiscountNet, 2) }}</td>
                <td class="invoice-product-price-cell">{{ formatPriceDisplay(detail.taxe, 2) }}</td>
                <td class="invoice-product-total-cell">{{ formatPriceDisplay(detail.total, 2) }}</td>
              </tr>
            </tbody>
          </table>

          <!-- Products Cards - Mobile/Tablet View -->
          <div class="invoice-products-mobile">
            <div class="invoice-products-mobile-header">PRODUCTS</div>
            <div 
              v-for="(detail, index) in details" 
              :key="index" 
              class="invoice-product-card"
            >
              <div class="invoice-product-card-header">
                <div class="invoice-product-card-name">
                  {{detail.name}}
                  <b-badge v-if="detail.shipment_status === 'shipped'" variant="success" class="ml-1">Shipped</b-badge>
                  <b-badge v-else-if="detail.shipment_status === 'partial'" variant="warning" class="ml-1">Partially shipped</b-badge>
                </div>
                <div class="invoice-product-card-total">{{ formatPriceDisplay(detail.total, 2) }}</div>
              </div>
              <div class="invoice-product-card-body">
                <div class="invoice-product-card-row">
                  <span class="invoice-product-card-label">Code:</span>
                  <span class="invoice-product-card-value">{{detail.code}}</span>
                </div>
                <div v-if="detail.is_imei && detail.imei_number !== null" class="invoice-product-card-row">
                  <span class="invoice-product-card-label">SN:</span>
                  <span class="invoice-product-card-value">{{detail.imei_number}}</span>
                </div>
                <div v-if="detail.is_batch_tracked && (detail.batches || []).length > 0" class="invoice-product-card-batches">
                  <div class="invoice-product-batches-title">{{ $t('Batches') || 'Batches' }}</div>
                  <div class="invoice-product-batch-chips">
                    <span v-for="(b, bIdx) in detail.batches" :key="'mb-' + index + '-' + bIdx" class="invoice-product-batch-chip">
                      <strong>{{ b.batch_no }}</strong>
                      <span v-if="b.expiry_date" :style="expiry_pill_style(b.expiry_date)">{{ b.expiry_date }}</span>
                      <span class="invoice-product-batch-qty">× {{ formatNumber(Number(b.qty) || 0, 2) }}</span>
                    </span>
                  </div>
                </div>
                <div class="invoice-product-card-details">
                  <div class="invoice-product-card-detail-item">
                    <span class="invoice-product-card-detail-label">Price:</span>
                    <span class="invoice-product-card-detail-value">{{ formatPriceDisplay(detail.price, 2) }}</span>
                  </div>
                  <div class="invoice-product-card-detail-item">
                    <span class="invoice-product-card-detail-label">Qty:</span>
                    <span class="invoice-product-card-detail-value">{{formatNumber(detail.quantity,2)}} {{detail.unit_sale}}</span>
                  </div>
                  <div class="invoice-product-card-detail-item">
                    <span class="invoice-product-card-detail-label">Disc:</span>
                    <span class="invoice-product-card-detail-value discount">{{ formatPriceDisplay(detail.DiscountNet, 2) }}</span>
                  </div>
                  <div class="invoice-product-card-detail-item">
                    <span class="invoice-product-card-detail-label">Tax:</span>
                    <span class="invoice-product-card-detail-value">{{ formatPriceDisplay(detail.taxe, 2) }}</span>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- Summary Section -->
          <table class="invoice-summary-wrapper">
            <tr>
              <td class="invoice-summary-spacer"></td>
              <td class="invoice-summary-cell">
                <table class="invoice-summary-table">
                  <tr class="invoice-summary-row">
                    <td class="invoice-summary-label">Total Quantity:</td>
                    <td class="invoice-summary-value">{{ formatNumber(totalQuantity, 2) }}</td>
                  </tr>
                  <tr class="invoice-summary-row-alt">
                    <td class="invoice-summary-label">Subtotal:</td>
                    <td class="invoice-summary-value">{{ formatPriceWithSymbol(currentUser.currency, invoiceSubtotal, 2) }}</td>
                  </tr>
                  <tr class="invoice-summary-row">
                    <td class="invoice-summary-label">Order Tax:</td>
                    <td class="invoice-summary-value">{{ formatPriceWithSymbol(currentUser.currency, sale.TaxNet, 2) }}</td>
                  </tr>
                  <tr v-for="tax in tax_summary" :key="tax.code" class="invoice-summary-row-alt">
                    <td class="invoice-summary-label">{{ tax.name }} ({{ tax.code }}):</td>
                    <td class="invoice-summary-value">
                      {{ tax.behavior === 'deductive' ? '- ' : '' }}{{ formatPriceWithSymbol(currentUser.currency, tax.amount, 2) }}
                    </td>
                  </tr>
                  <tr class="invoice-summary-row-alt">
                    <td class="invoice-summary-label">Discount:</td>
                    <td class="invoice-summary-discount-value">
                      <template v-if="String(sale.discount_Method || '2') === '1'">
                        - {{ formatNumber(sale.discount, 2) }}% ({{ formatPriceWithSymbol(currentUser.currency, manualSaleDiscountAmount, 2) }})
                      </template>
                      <template v-else>
                        - {{ formatPriceWithSymbol(currentUser.currency, manualSaleDiscountAmount, 2) }}
                      </template>
                    </td>
                  </tr>
                  <tr v-if="sale.discount_from_points && Number(sale.discount_from_points) > 0" class="invoice-summary-row-alt">
                    <td class="invoice-summary-label">Discount from Points:</td>
                    <td class="invoice-summary-discount-value">- {{ formatPriceWithSymbol(currentUser.currency, sale.discount_from_points, 2) }}</td>
                  </tr>
                  <tr class="invoice-summary-row">
                    <td class="invoice-summary-label">Shipping:</td>
                    <td class="invoice-summary-value">{{ formatPriceWithSymbol(currentUser.currency, sale.shipping, 2) }}</td>
                  </tr>
                  <tr class="invoice-summary-total-row">
                    <td class="invoice-summary-total-label">TOTAL:</td>
                    <td class="invoice-summary-total-value">{{ formatPriceWithSymbol(currentUser.currency, sale.GrandTotal, 2) }}</td>
                  </tr>
                  <tr class="invoice-summary-paid-row">
                    <td class="invoice-summary-paid-label">Paid Amount:</td>
                    <td class="invoice-summary-paid-value">{{ formatPriceWithSymbol(currentUser.currency, sale.paid_amount, 2) }}</td>
                  </tr>
                  <tr class="invoice-summary-row">
                    <td class="invoice-summary-label">This Invoice Due:</td>
                    <td class="invoice-summary-value">{{ formatPriceWithSymbol(currentUser.currency, sale.due, 2) }}</td>
                  </tr>
                  <tr class="invoice-summary-row">
                    <td class="invoice-summary-label">All Customer Invoice Due:</td>
                    <td class="invoice-summary-value">{{ formatPriceWithSymbol(currentUser.currency, sale.customer_invoice_due, 2) }}</td>
                  </tr>
                  <tr v-if="Number(sale.opening_balance || 0) > 0" class="invoice-summary-row">
                    <td class="invoice-summary-label">Opening Balance:</td>
                    <td class="invoice-summary-value">{{ formatPriceWithSymbol(currentUser.currency, sale.opening_balance, 2) }}</td>
                  </tr>
                  <tr v-if="Number(sale.customer_return_due || 0) > 0" class="invoice-summary-row">
                    <td class="invoice-summary-label">Less Return Due:</td>
                    <td class="invoice-summary-discount-value">- {{ formatPriceWithSymbol(currentUser.currency, sale.customer_return_due, 2) }}</td>
                  </tr>
                  <tr class="invoice-summary-due-row">
                    <td class="invoice-summary-due-label">Total Customer Due:</td>
                    <td class="invoice-summary-due-value">{{ formatPriceWithSymbol(currentUser.currency, sale.customer_total_due, 2) }}</td>
                  </tr>
                </table>
              </td>
            </tr>
          </table>

          <!-- Footer -->
          <div class="invoice-footer">
            <div v-if="company.is_invoice_footer && company.invoice_footer" class="invoice-footer-text">
              <p>{{company.invoice_footer}}</p>
            </div>
            <div class="invoice-footer-thanks">
              <p>Thank you for your business!</p>
            </div>
          </div>
        </div>
      </div>
    </b-card>
    <b-card v-if="!isLoading" class="mt-4 no-print">
      <div class="d-flex justify-content-between align-items-center flex-wrap mb-3">
        <h5 class="font-weight-bold mb-0" style="color: #111827;">
          <lucide-icon name="history" class="mr-2" />Sale Change &amp; Exchange Log
        </h5>
        <span v-if="changeLogLoading" class="small text-muted">Loading...</span>
      </div>

      <div
        v-if="changeLogData && changeLogData.sale"
        class="border rounded p-3 mb-3 d-flex justify-content-between flex-wrap"
        style="background: #f8f9fc; border-color: #e2e8f0 !important; color: #1f2937;"
      >
        <div>
          <div class="font-weight-bold" style="color: #111827; font-size: 15px;">
            {{ changeLogData.sale.Ref }}
            <span class="badge badge-primary ml-1">{{ changeLogData.sale.statut }}</span>
          </div>
          <div class="small mt-1" style="color: #4b5563;">
            Customer: <strong style="color: #111827;">{{ changeLogData.sale.client_name || '-' }}</strong>
          </div>
        </div>
        <div class="text-md-right small" style="color: #4b5563;">
          <div>
            Created by: <strong style="color: #111827;">{{ changeLogData.sale.created_by }}</strong>
            <span v-if="changeLogData.sale.created_by_role" class="badge badge-info ml-1">
              {{ changeLogData.sale.created_by_role }}
            </span>
          </div>
          <div class="mt-1" style="color: #4b5563;">{{ formatChangeDate(changeLogData.sale.created_at) }}</div>
        </div>
      </div>

      <!-- Product Exchanges Section -->
      <div v-if="changeLogExchanges.length" class="mb-4">
        <h6 class="font-weight-bold text-primary mb-2">
          <lucide-icon name="refresh-cw" class="mr-1" /> Product Exchanges ({{ changeLogExchanges.length }})
        </h6>
        <div
          v-for="ex in changeLogExchanges"
          :key="'detail-ex-' + ex.id"
          class="border rounded p-3 mb-2 bg-white"
          style="border-color: #e2e8f0 !important;"
        >
          <div class="d-flex justify-content-between align-items-center flex-wrap mb-2 pb-2 border-bottom">
            <div class="small" style="color: #374151;">
              Changed by: <strong style="color: #111827;">{{ ex.changed_by || 'System' }}</strong>
              <span v-if="ex.changed_by_role" class="badge badge-info ml-1">{{ ex.changed_by_role }}</span>
            </div>
            <div class="small" style="color: #4b5563;">
              <span v-if="ex.created_at">{{ formatChangeDate(ex.created_at) }}</span>
              <span class="badge ml-1" :class="ex.status === 'completed' ? 'badge-success' : 'badge-warning'">
                {{ ex.status }}
              </span>
            </div>
          </div>

          <b-row>
            <b-col md="6" class="mb-2">
              <div class="small font-weight-bold text-danger mb-1">Previous / Returned Item(s)</div>
              <div v-for="(item, idx) in ex.returned_items || []" :key="'detail-ret-' + idx" class="small" style="color: #1f2937;">
                <strong>{{ item.name }}</strong>
                <span v-if="item.code" style="color: #6b7280;"> ({{ item.code }})</span>
                &times; {{ formatNumber(item.quantity, 2) }}
                <span v-if="item.total" style="color: #4b5563;"> — {{ formatPriceWithSymbol(currentUser.currency, item.total, 2) }}</span>
              </div>
            </b-col>
            <b-col md="6" class="mb-2">
              <div class="small font-weight-bold text-success mb-1">New / Replacement Item(s)</div>
              <template v-if="ex.replacement_items && ex.replacement_items.length">
                <div v-for="(item, idx) in ex.replacement_items" :key="'detail-rep-' + idx" class="small" style="color: #1f2937;">
                  <strong>{{ item.name }}</strong>
                  <span v-if="item.code" style="color: #6b7280;"> ({{ item.code }})</span>
                  &times; {{ formatNumber(item.quantity, 2) }}
                  <span v-if="item.total" style="color: #4b5563;"> — {{ formatPriceWithSymbol(currentUser.currency, item.total, 2) }}</span>
                </div>
              </template>
              <div v-else-if="ex.status === 'awaiting_replacement'" class="small">
                <router-link
                  :to="{ name: 'store_sale', query: { exchange_id: ex.id } }"
                  class="btn btn-sm btn-primary"
                >
                  Continue exchange
                </router-link>
              </div>
              <div v-else class="small text-muted">Exchange cancelled</div>
            </b-col>
          </b-row>

          <div class="small mt-2 pt-2 border-top d-flex flex-wrap align-items-center" style="gap: 14px; color: #4b5563;">
            <span v-if="ex.original_sale_ref">
              Original Sale:
              <router-link :to="{ name: 'detail_sale', params: { id: ex.original_sale_id } }">
                {{ ex.original_sale_ref }}
              </router-link>
            </span>
            <span v-if="ex.sale_return_ref">
              Return:
              <router-link :to="{ name: 'detail_sale_return', params: { id: ex.sale_return_id } }">
                {{ ex.sale_return_ref }}
              </router-link>
              ({{ formatPriceWithSymbol(currentUser.currency, ex.return_credit, 2) }})
            </span>
            <span v-if="ex.replacement_sale_ref">
              Replacement Sale:
              <router-link :to="{ name: 'detail_sale', params: { id: ex.replacement_sale_id } }">
                {{ ex.replacement_sale_ref }}
              </router-link>
              <span v-if="ex.replacement_total !== undefined">
                ({{ formatPriceWithSymbol(currentUser.currency, ex.replacement_total, 2) }})
              </span>
            </span>
            <span v-if="ex.replacement_sale_id && ex.difference !== undefined" class="font-weight-bold" style="color: #111827;">
              <template v-if="ex.difference > 0">
                Customer paid/owes difference: {{ formatPriceWithSymbol(currentUser.currency, ex.difference, 2) }}
              </template>
              <template v-else-if="ex.difference < 0">
                Remaining customer credit: {{ formatPriceWithSymbol(currentUser.currency, Math.abs(ex.difference), 2) }}
              </template>
              <template v-else>Even exchange</template>
            </span>
          </div>
        </div>
      </div>

      <!-- Order / Sale Item Changes Section -->
      <div v-if="changeLogItemChanges.length">
        <h6 class="font-weight-bold mb-2" style="color: #111827;">
          <lucide-icon name="edit-3" class="mr-1" /> Order / Sale Item Changes ({{ changeLogItemChanges.length }})
        </h6>
        <div class="table-responsive">
          <table class="table table-sm table-bordered mb-0">
            <thead style="background: #f1f5f9; color: #1f2937;">
              <tr>
                <th>Date &amp; Time</th>
                <th>Changed By</th>
                <th>Action</th>
                <th>Previous Item</th>
                <th>New Item</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="chg in changeLogItemChanges" :key="'detail-chg-' + chg.id">
                <td class="small text-nowrap" style="color: #374151;">{{ formatChangeDate(chg.changed_at) }}</td>
                <td class="small">
                  <strong style="color: #111827;">{{ chg.changed_by || 'System' }}</strong>
                  <div v-if="chg.changed_by_role">
                    <span class="badge badge-info">{{ chg.changed_by_role }}</span>
                  </div>
                </td>
                <td>
                  <span class="badge" :class="changeActionBadge(chg.action)">
                    {{ changeActionLabel(chg.action) }}
                  </span>
                </td>
                <td class="small">
                  <template v-if="chg.old_item">
                    <strong class="text-danger">{{ chg.old_item.name }}</strong>
                    <div style="color: #4b5563;">
                      <span v-if="chg.old_item.code">{{ chg.old_item.code }} · </span>
                      Qty: {{ chg.old_item.quantity }}
                      <span v-if="chg.old_item.total"> · {{ formatPriceWithSymbol(currentUser.currency, chg.old_item.total, 2) }}</span>
                    </div>
                  </template>
                  <span v-else class="text-muted">—</span>
                </td>
                <td class="small">
                  <template v-if="chg.new_item">
                    <strong class="text-success">{{ chg.new_item.name }}</strong>
                    <div style="color: #4b5563;">
                      <span v-if="chg.new_item.code">{{ chg.new_item.code }} · </span>
                      Qty: {{ chg.new_item.quantity }}
                      <span v-if="chg.new_item.total"> · {{ formatPriceWithSymbol(currentUser.currency, chg.new_item.total, 2) }}</span>
                    </div>
                  </template>
                  <span v-else class="text-muted">—</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div
        v-if="!changeLogLoading && !changeLogExchanges.length && !changeLogItemChanges.length"
        class="text-center py-4 border rounded small"
        style="background: #ffffff; border-color: #e2e8f0 !important; color: #6b7280;"
      >
        No item changes or product exchanges recorded for this sale yet.
      </div>
    </b-card>
  </div>
</template>

<script>

import { mapActions, mapGetters } from "vuex";
import NProgress from "nprogress";
import {
  formatPriceDisplay as formatPriceDisplayHelper,
  getPriceFormatSetting
} from "../../../../utils/priceFormat";
import Util from "../../../../utils/index";

export default {
  computed: {
    ...mapGetters(["currentUserPermissions", "currentUser"]),

    changeLogExchanges() {
      if (this.changeLogData && Array.isArray(this.changeLogData.exchanges)) {
        return this.changeLogData.exchanges;
      }
      return this.exchange ? [this.exchange] : [];
    },

    changeLogItemChanges() {
      if (this.changeLogData && Array.isArray(this.changeLogData.item_changes)) {
        return this.changeLogData.item_changes;
      }
      return Array.isArray(this.item_changes) ? this.item_changes : [];
    },

    canEditSale() {
      if (!this.sale || this.sale.sale_has_return !== "no") return false;
      if (!Array.isArray(this.currentUserPermissions)) return false;
      if (this.currentUserPermissions.includes("Sales_edit")) return true;
      if (!this.currentUserPermissions.includes("Sales_edit_order")) return false;
      const shipStatus = String(this.sale.shipping_status || "").toLowerCase().trim();
      if (this.sale.statut !== "ordered" || shipStatus === "delivered") return false;
      if (this.sale.has_unshipped_items !== undefined) {
        return !!this.sale.has_unshipped_items;
      }
      return !["packed", "shipped", "delivered"].includes(shipStatus) && !this.sale.has_delivered_items;
    },

    totalQuantity() {
      const details = Array.isArray(this.details) ? this.details : [];
      return details.reduce((total, detail) => {
        const quantity = Number(detail && detail.quantity);
        return total + (Number.isFinite(quantity) ? quantity : 0);
      }, 0);
    },

    // Sum of line totals before order-level tax/discount/shipping
    invoiceSubtotal() {
      try {
        const details = Array.isArray(this.details) ? this.details : [];
        return details.reduce((sum, d) => {
          const n = Number(d && d.total != null ? d.total : 0);
          return sum + (Number.isFinite(n) ? n : 0);
        }, 0);
      } catch (e) {
        return 0;
      }
    },

    // Manual discount amount only (excluding discount from points)
    manualSaleDiscountAmount() {
      try {
        const sale = this.sale || {};
        const discMethod = String(sale.discount_Method || '2');
        const discVal = Number(sale.discount || 0);
        // Use actual order subtotal from line totals
        const subtotal = Number(this.invoiceSubtotal || 0);
        if (!Number.isFinite(subtotal) || subtotal <= 0) {
          return 0;
        }

        if (discMethod === '1') {
          // Percentage discount: use subtotal * %
          return parseFloat((subtotal * (discVal / 100)).toFixed(2));
        }
        // Fixed discount
        return parseFloat(Math.min(discVal, subtotal).toFixed(2));
      } catch (e) {
        return 0;
      }
    },
  },
  metaInfo: {
    title: "Detail Sale"
  },

  data() {
    return {
      isLoading: true,
      sale: {},
      details: [],
      item_changes: [],
      exchange: null,
      changeLogData: null,
      changeLogLoading: false,
      tax_summary: [],
      variants: [],
      company: {},
      email: {
        to: "",
        subject: "",
        message: "",
        client_name: "",
        Sale_Ref: ""
      },
      // Optional price format key for frontend display (loaded from system settings/localStorage)
      price_format_key: null
    };
  },

  methods: {
    changeItemLabel(item) {
      if (!item) return 'Unknown product';
      const variant = item.variant ? ` [${item.variant}]` : '';
      const code = item.code ? ` (${item.code})` : '';
      return `${item.name || 'Unknown product'}${variant}${code}`;
    },

    changeActionLabel(action) {
      if (action === "product_replaced") return "Replaced";
      if (action === "product_removed") return "Removed";
      if (action === "product_added") return "Added";
      if (action === "moved_to_order") return "Moved to Sale Order";
      return action || "Changed";
    },

    changeActionBadge(action) {
      if (action === "product_replaced") return "badge-warning";
      if (action === "product_removed") return "badge-danger";
      if (action === "product_added") return "badge-success";
      if (action === "moved_to_order") return "badge-info";
      return "badge-secondary";
    },

    Get_Change_Log() {
      const id = this.$route.params.id;
      this.changeLogLoading = true;
      axios
        .get(`sales/${id}/change-log`)
        .then(response => {
          this.changeLogData = response.data || null;
          this.changeLogLoading = false;
        })
        .catch(() => {
          this.changeLogLoading = false;
        });
    },

    formatChangeDate(value) {
      if (!value) return '';
      const date = new Date(value);
      return Number.isNaN(date.getTime()) ? value : date.toLocaleString();
    },

    getCreditBadgeClass(status) {
      if (status === 'Paid') return 'badge badge-outline-success';
      if (status === 'Overdue') return 'badge badge-outline-danger';
      if (status === 'Due Today') return 'badge badge-outline-warning';
      return 'badge badge-outline-info';
    },
   

    //----------------------------------- Invoice Sale PDF  -------------------------\\
    Sale_PDF() {
      // Start the progress bar.
      NProgress.start();
      NProgress.set(0.1);
      let id = this.$route.params.id;
     
       axios
        .get(`sale_pdf/${id}`, {
          responseType: "blob", // important
          headers: {
            "Content-Type": "application/json"
          }
        })
        .then(response => {
          const url = window.URL.createObjectURL(new Blob([response.data]));
          const link = document.createElement("a");
          link.href = url;
          link.setAttribute("download", "Sale_" + this.sale.Ref + ".pdf");
          document.body.appendChild(link);
          link.click();
          // Complete the animation of the  progress bar.
          setTimeout(() => NProgress.done(), 500);
        })
        .catch(() => {
          // Complete the animation of the  progress bar.
          setTimeout(() => NProgress.done(), 500);
        });
    },

     //------ Toast
    makeToast(variant, msg, title) {
      this.$root.$bvToast.toast(msg, {
        title: title,
        variant: variant,
        solid: true
      });
    },

    //------------------------------Formetted Numbers -------------------------\\
    formatNumber(number, dec) {
      const value = (typeof number === "string"
        ? number
        : number.toString()
      ).split(".");
      if (dec <= 0) return value[0];
      let formated = value[1] || "";
      if (formated.length > dec)
        return `${value[0]}.${formated.substr(0, dec)}`;
      while (formated.length < dec) formated += "0";
      return `${value[0]}.${formated}`;
    },

    // Price formatting for display only (does NOT affect calculations or stored values)
    // Uses the global/system price_format setting when available; otherwise falls back
    // to the existing formatNumber helper to preserve current behavior.
    formatPriceDisplay(number, dec) {
      try {
        const decimals = Number.isInteger(dec) ? dec : 0;
        const key = this.price_format_key || getPriceFormatSetting({ store: this.$store });
        if (key) {
          this.price_format_key = key;
        }
        const effectiveKey = key || null;
        return formatPriceDisplayHelper(number, decimals, effectiveKey);
      } catch (e) {
        return this.formatNumber(number, dec);
      }
    },

    formatPriceWithSymbol(symbol, number, dec) {
      const safeSymbol = symbol || "";
      const value = this.formatPriceDisplay(number, dec);
      return safeSymbol ? `${safeSymbol} ${value}` : value;
    },

    //------------------------------ Format Display Date -------------------------\\
    formatDisplayDate(value) {
      const dateFormat = this.$store.getters.getDateFormat || Util.getDateFormat(this.$store);
      return Util.formatDisplayDate(value, dateFormat);
    },

    //------------------------------ Expiry Pill Style -------------------------\\
    expiry_pill_style(dateStr) {
      const base = {
        display: "inline-block",
        padding: "2px 8px",
        fontSize: "11px",
        fontWeight: "600",
        borderRadius: "10px",
        marginLeft: "6px",
      };
      if (!dateStr) return Object.assign({}, base, { background: "#f3f4f6", color: "#6b7280" });
      const today = new Date();
      today.setHours(0, 0, 0, 0);
      const exp = new Date(dateStr);
      if (isNaN(exp.getTime())) return Object.assign({}, base, { background: "#f3f4f6", color: "#6b7280" });
      exp.setHours(0, 0, 0, 0);
      const diffDays = Math.round((exp - today) / (1000 * 60 * 60 * 24));
      if (diffDays < 0) return Object.assign({}, base, { background: "#fee2e2", color: "#991b1b" });
      if (diffDays <= 30) return Object.assign({}, base, { background: "#fef3c7", color: "#92400e" });
      return Object.assign({}, base, { background: "#dcfce7", color: "#166534" });
    },

    //------------------------------ Get Status Badge Class -------------------------\\
    getStatusBadgeClass(status) {
      const statusLower = (status || '').toLowerCase();
      const statusClasses = {
        'completed': 'invoice-status-badge invoice-status-completed',
        'paid': 'invoice-status-badge invoice-status-completed',
        'pending': 'invoice-status-badge invoice-status-pending',
        'unpaid': 'invoice-status-badge invoice-status-pending',
        'partial': 'invoice-status-badge invoice-status-partial',
      };
      return statusClasses[statusLower] || 'invoice-status-badge invoice-status-default';
    },

    //------------------------------ Get Payment Badge Class -------------------------\\
    getPaymentBadgeClass(paymentStatus) {
      const paymentLower = (paymentStatus || '').toLowerCase();
      const paymentClasses = {
        'paid': 'invoice-status-badge invoice-status-completed',
        'pending': 'invoice-status-badge invoice-status-pending',
        'unpaid': 'invoice-status-badge invoice-status-pending',
        'partial': 'invoice-status-badge invoice-status-partial',
      };
      return paymentClasses[paymentLower] || 'invoice-status-badge invoice-status-default';
    },

    //------------------------------ Print -------------------------\\
    print() {
      // Fetch HTML from sale_pdf.blade.php template and print it
      NProgress.start();
      NProgress.set(0.1);
      let id = this.$route.params.id;
      let printWindow = null;
      let printTriggered = false;
      let closeTimeout = null;
      
      axios
        .get(`sale_print_html/${id}`)
        .then(response => {
          // Create a new window with the HTML content
          printWindow = window.open('', '_blank', 'width=800,height=600');
          if (printWindow) {
            printWindow.document.open();
            printWindow.document.write(response.data);
            printWindow.document.close();
            
            // Function to close the print window
            const closePrintWindow = () => {
              if (closeTimeout) {
                clearTimeout(closeTimeout);
              }
              if (printWindow && !printWindow.closed) {
                printWindow.close();
              }
            };
            
            // Function to trigger print once
            const triggerPrint = () => {
              if (printTriggered) {
                return; // Already triggered, don't trigger again
              }
              
              if (printWindow && printWindow.document.readyState === 'complete') {
                printTriggered = true;
                try {
                  // Trigger print
                  printWindow.focus();
                  printWindow.print();
                  
                  // Listen for print dialog close (whether user prints or cancels)
                  // afterprint event fires when print dialog closes (modern browsers)
                  const handleAfterPrint = () => {
                    closePrintWindow();
                  };
                  
                  printWindow.addEventListener('afterprint', handleAfterPrint, { once: true });
                  
                  // Also use matchMedia listener as fallback for better browser support
                  if (printWindow.matchMedia) {
                    const mediaQueryList = printWindow.matchMedia('print');
                    const handleMediaChange = (mql) => {
                      if (!mql.matches) {
                        // Print dialog closed
                        closePrintWindow();
                        mediaQueryList.removeListener(handleMediaChange);
                      }
                    };
                    mediaQueryList.addListener(handleMediaChange);
                  }
                  
                  // Fallback: close window after reasonable delay if events don't fire
                  // This handles edge cases and older browsers
                  closeTimeout = setTimeout(closePrintWindow, 2000);
                } catch (e) {
                  console.error('Print error:', e);
                  closePrintWindow();
                }
              }
            };
            
            // Wait for content to load, then print
            if (printWindow.document.readyState === 'complete') {
              // Content already loaded
              setTimeout(triggerPrint, 100);
            } else {
              // Wait for load event
              printWindow.onload = function() {
                setTimeout(triggerPrint, 100);
              };
            }
          }
          
          setTimeout(() => NProgress.done(), 500);
        })
        .catch(error => {
          console.error('Print error:', error);
          this.makeToast('danger', this.$t('PrintError') || 'Print failed', this.$t('Failed'));
          if (printWindow && !printWindow.closed) {
            printWindow.close();
          }
          setTimeout(() => NProgress.done(), 500);
        });
    },


    Send_Email() {
      // Start the progress bar.
      NProgress.start();
      NProgress.set(0.1);
      let id = this.$route.params.id;
      axios
        .post("sales_send_email", {
          id: id,
        })
        .then(response => {
          // Complete the animation of the  progress bar.
          setTimeout(() => NProgress.done(), 500);
          this.makeToast(
            "success",
            this.$t("SendEmail"),
            this.$t("Success")
          );
        })
        .catch(error => {
          // Complete the animation of the  progress bar.
          setTimeout(() => NProgress.done(), 500);
          this.makeToast("danger", this.$t("SMTPIncorrect"), this.$t("Failed"));
        });
    },

    //---------SMS notification
     Sale_SMS() {
      // Start the progress bar.
      NProgress.start();
      NProgress.set(0.1);
      let id = this.$route.params.id;
      axios
        .post("sales_send_sms", {
          id: id,
        })
        .then(response => {
          // Complete the animation of the  progress bar.
          setTimeout(() => NProgress.done(), 500);
          this.makeToast(
            "success",
            this.$t("Send_SMS"),
            this.$t("Success")
          );
        })
        .catch(error => {
          // Complete the animation of the  progress bar.
          setTimeout(() => NProgress.done(), 500);
          this.makeToast("danger", this.$t("sms_config_invalid"), this.$t("Failed"));
        });
    },

    //----------------------------------- Get Details Sale ------------------------------\\
    Get_Details() {
      let id = this.$route.params.id;
      axios
        .get(`sales/${id}`)
        .then(response => {
          this.sale = response.data.sale;
          this.details = response.data.details;
          this.item_changes = response.data.item_changes || [];
          this.exchange = response.data.exchange || null;
          this.company = response.data.company;
          this.tax_summary = this.summarizeTaxes(response.data.taxes || []);
          this.isLoading = false;
        })
        .catch(response => {
          setTimeout(() => {
            this.isLoading = false;
          }, 500);
        });
    },

    summarizeTaxes(taxes) {
      const summary = {};
      taxes.forEach(tax => {
        if (!summary[tax.tax_code]) {
          summary[tax.tax_code] = {
            code: tax.tax_code,
            name: tax.tax_name,
            behavior: tax.behavior,
            amount: 0
          };
        }
        summary[tax.tax_code].amount += Number(tax.tax_amount || 0);
      });
      return Object.values(summary);
    },

    //------------------------------------------ DELETE Sale ------------------------------\\
    Delete_Sale() {
      let id = this.$route.params.id;
      this.$swal({
        title: this.$t("Delete_Title"),
        text: this.$t("Delete_Text"),
        type: "warning",
        showCancelButton: true,
        confirmButtonColor: "#3085d6",
        cancelButtonColor: "#d33",
        cancelButtonText: this.$t("Delete_cancelButtonText"),
        confirmButtonText: this.$t("Delete_confirmButtonText")
      }).then(result => {
        if (result.value) {
          axios
            .delete("sales/" + id)
            .then(() => {
              this.$swal(
                this.$t("Delete_Deleted"),
                this.$t("Deleted_in_successfully"),
                "success"
              );
              this.$router.push({ name: "index_sales" });
            })
            .catch(() => {
              this.$swal(
                this.$t("Delete_Failed"),
                this.$t("Delete_Therewassomethingwronge"),
                "warning"
              );
            });
        }
      });
    }
  }, //end Methods

  //----------------------------- Created function-------------------

  watch: {
    "$route.params.id"(newId, oldId) {
      if (newId && newId !== oldId) {
        this.isLoading = true;
        this.changeLogData = null;
        this.Get_Details();
        this.Get_Change_Log();
      }
    }
  },

  created: function() {
    this.Get_Details();
    this.Get_Change_Log();
  }
};
</script>

<style scoped>
.main-content {
  width: 100%;
  max-width: 100%;
  overflow-x: hidden;
}

.action-buttons-wrapper {
  display: flex;
  flex-wrap: wrap;
  gap: 1rem;
  align-items: center;
  padding: 1rem 0;
}

.button-group {
  display: flex;
  gap: 0.75rem;
  align-items: center;
}

.action-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.5rem;
  padding: 0.625rem 1.25rem;
  font-size: 0.875rem;
  font-weight: 500;
  border: none;
  border-radius: 0.5rem;
  cursor: pointer;
  transition: all 0.3s ease;
  box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
  text-decoration: none;
  position: relative;
  overflow: hidden;
}

.action-btn i {
  font-size: 1rem;
  line-height: 1;
}

.action-btn span {
  white-space: nowrap;
}

.action-btn:hover {
  transform: translateY(-2px);
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
}

.action-btn:active {
  transform: translateY(0);
  box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
}

/* Back Button */
.btn-back {
  background: linear-gradient(135deg, #6c757d 0%, #5a6268 100%);
  color: #ffffff;
}

.btn-back:hover {
  background: linear-gradient(135deg, #5a6268 0%, #545b62 100%);
  color: #ffffff;
}

/* Edit Button */
.btn-edit {
  background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
  color: #ffffff;
}

.btn-edit:hover {
  background: linear-gradient(135deg, #218838 0%, #1aa179 100%);
  color: #ffffff;
}

/* Delete Button */
.btn-delete {
  background: linear-gradient(135deg, #dc3545 0%, #c82333 100%);
  color: #ffffff;
}

.btn-delete:hover {
  background: linear-gradient(135deg, #c82333 0%, #bd2130 100%);
  color: #ffffff;
}

/* Email Button */
.btn-email {
  background: linear-gradient(135deg, #17a2b8 0%, #138496 100%);
  color: #ffffff;
}

.btn-email:hover {
  background: linear-gradient(135deg, #138496 0%, #117a8b 100%);
  color: #ffffff;
}

/* SMS Button */
.btn-sms {
  background: linear-gradient(135deg, #6c757d 0%, #5a6268 100%);
  color: #ffffff;
}

.btn-sms:hover {
  background: linear-gradient(135deg, #5a6268 0%, #545b62 100%);
  color: #ffffff;
}

/* PDF Button */
.btn-pdf {
  background: linear-gradient(135deg, #007bff 0%, #0056b3 100%);
  color: #ffffff;
}

.btn-pdf:hover {
  background: linear-gradient(135deg, #0056b3 0%, #004085 100%);
  color: #ffffff;
}

/* Print Button */
.btn-print {
  background: linear-gradient(135deg, #ffc107 0%, #e0a800 100%);
  color: #212529;
}

.btn-print:hover {
  background: linear-gradient(135deg, #e0a800 0%, #d39e00 100%);
  color: #212529;
}

/* Return Sale Button */
.btn-return {
  background: linear-gradient(135deg, #fd7e14 0%, #e8590c 100%);
  color: #ffffff;
}

.btn-return:hover {
  background: linear-gradient(135deg, #e8590c 0%, #d9480f 100%);
  color: #ffffff;
}

/* Exchange Product Button */
.btn-exchange {
  background: linear-gradient(135deg, #6f42c1 0%, #59359a 100%);
  color: #ffffff;
}

.btn-exchange:hover {
  background: linear-gradient(135deg, #59359a 0%, #492880 100%);
  color: #ffffff;
}

/* Products - Desktop/Default Styles */
.invoice-products-mobile {
  display: none;
}

.invoice-products-desktop {
  display: table;
}

/* Responsive Design - Tablet */
@media (max-width: 1024px) and (min-width: 769px) {
  .invoice-print {
    padding: 12px 15px;
    font-size: 8.5pt;
  }

  .invoice-header-table {
    margin-bottom: 10px;
  }

  .invoice-logo {
    max-height: 50px;
    max-width: 150px;
  }

  .invoice-main-title {
    font-size: 16pt;
  }

  /* Bill To / From - Stack vertically on tablet */
  .invoice-billto-table {
    display: block;
    margin-bottom: 15px;
  }

  .invoice-billto-table tr {
    display: block;
  }

  .invoice-billto-cell {
    display: block;
    width: 100% !important;
    margin-bottom: 12px;
  }

  .invoice-spacer-cell {
    display: none;
  }

  /* Show mobile cards on tablet, hide desktop table */
  .invoice-products-desktop {
    display: none;
  }

  .invoice-products-mobile {
    display: block;
    margin-bottom: 15px;
  }

  .invoice-products-mobile-header {
    font-size: 10pt;
    padding: 10px 14px;
  }

  .invoice-product-card {
    padding: 14px;
  }

  .invoice-product-card-name {
    font-size: 10pt;
  }

  .invoice-product-card-total {
    font-size: 11pt;
  }

  .invoice-product-card-row {
    font-size: 8pt;
  }

  .invoice-product-card-detail-label {
    font-size: 7.5pt;
  }

  .invoice-product-card-detail-value {
    font-size: 9pt;
  }

  /* Summary - Full width on tablet for better visibility */
  .invoice-summary-wrapper {
    display: block;
    margin-bottom: 15px;
  }

  .invoice-summary-wrapper tr {
    display: block;
  }

  .invoice-summary-spacer {
    display: none;
  }

  .invoice-summary-cell {
    display: block;
    width: 100% !important;
  }

  .invoice-summary-table {
    width: 100%;
  }

  .invoice-summary-label,
  .invoice-summary-value,
  .invoice-summary-discount-value {
    padding: 6px 12px;
    font-size: 8pt;
  }

  .invoice-summary-value,
  .invoice-summary-discount-value {
    text-align: right !important;
  }

  .invoice-summary-total-label,
  .invoice-summary-total-value {
    padding: 8px 12px;
    font-size: 10pt;
  }

  .invoice-summary-total-value {
    text-align: right !important;
  }

  .invoice-summary-paid-label,
  .invoice-summary-paid-value,
  .invoice-summary-due-label,
  .invoice-summary-due-value {
    padding: 6px 12px;
    font-size: 8.5pt;
  }

  .invoice-summary-paid-value,
  .invoice-summary-due-value {
    text-align: right !important;
  }
}

/* Responsive Design - Mobile and Tablet */
@media (max-width: 768px) {
  .print-card {
    padding: 0.5rem;
  }

  .print-card .card-body {
    padding: 0.75rem;
  }

  .action-buttons-wrapper {
    flex-direction: column;
    align-items: stretch;
    gap: 0.75rem;
    padding: 0.75rem 0;
  }

  .button-group {
    flex-direction: row;
    flex-wrap: wrap;
    width: 100%;
    gap: 0.5rem;
  }

  .action-btn {
    flex: 1 1 auto;
    min-width: calc(50% - 0.25rem);
    justify-content: center;
    padding: 0.625rem 0.875rem;
    font-size: 0.8125rem;
  }

  .action-btn span {
    display: none;
  }

  .action-btn i {
    font-size: 1.1rem;
  }

  /* Invoice responsive styles */
  .invoice {
    padding: 10px;
    border-radius: 0;
    overflow-x: hidden;
    width: 100%;
    max-width: 100%;
  }

  .invoice-print {
    padding: 10px 12px;
    font-size: 8pt;
  }

  /* Header - Stack vertically on mobile */
  .invoice-header-table {
    display: block;
    margin-bottom: 15px;
  }

  .invoice-header-table tr {
    display: block;
  }

  .invoice-logo-cell {
    display: block;
    width: 100%;
    text-align: center;
    margin-bottom: 10px;
  }

  .invoice-logo {
    max-height: 50px;
    max-width: 150px;
  }

  .invoice-title-cell {
    display: block;
    width: 100%;
    text-align: center;
  }

  .invoice-main-title {
    font-size: 14pt;
    margin-bottom: 8px;
  }

  .invoice-ref-badge {
    font-size: 9pt;
    padding: 4px 10px;
    margin-bottom: 10px;
  }

  .invoice-meta-table {
    width: 100%;
    margin: 10px auto 0;
    max-width: 300px;
  }

  .invoice-meta-label,
  .invoice-meta-value {
    text-align: center;
    padding: 4px;
    font-size: 7.5pt;
  }

  /* Bill To / From - Stack vertically on mobile */
  .invoice-billto-table {
    display: block;
    margin-bottom: 15px;
  }

  .invoice-billto-table tr {
    display: block;
  }

  .invoice-billto-cell {
    display: block;
    width: 100% !important;
    margin-bottom: 12px;
  }

  .invoice-spacer-cell {
    display: none;
  }

  .invoice-box-header {
    font-size: 8.5pt;
    padding: 6px 10px;
  }

  .invoice-box-content {
    padding: 10px;
  }

  .invoice-box-name {
    font-size: 9.5pt;
  }

  .invoice-box-details {
    font-size: 7pt;
  }

  /* Products - Hide desktop table, show mobile cards */
  .invoice-products-desktop {
    display: none;
  }

  .invoice-products-mobile {
    display: block;
    margin-bottom: 15px;
  }

  .invoice-products-mobile-header {
    background: #1a56db;
    color: #ffffff;
    padding: 8px 12px;
    font-size: 9pt;
    font-weight: bold;
    text-transform: uppercase;
    border-radius: 4px 4px 0 0;
    margin-bottom: 0;
  }

  .invoice-product-card {
    border: 1px solid #e5e7eb;
    border-top: none;
    background: #ffffff;
    padding: 12px;
  }

  .invoice-product-card:nth-child(even) {
    background: #f9fafb;
  }

  .invoice-product-card:last-child {
    border-radius: 0 0 4px 4px;
  }

  .invoice-product-card-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 10px;
    padding-bottom: 8px;
    border-bottom: 1px solid #e5e7eb;
  }

  .invoice-product-card-name {
    font-size: 9pt;
    font-weight: 600;
    color: #1f2937;
    flex: 1;
    margin-right: 10px;
  }

  .invoice-product-card-total {
    font-size: 10pt;
    font-weight: bold;
    color: #1a56db;
    white-space: nowrap;
  }

  .invoice-product-card-body {
    display: flex;
    flex-direction: column;
    gap: 6px;
  }

  .invoice-product-card-row {
    display: flex;
    font-size: 7.5pt;
    color: #6b7280;
  }

  .invoice-product-card-label {
    font-weight: 600;
    color: #1f2937;
    margin-right: 8px;
    min-width: 50px;
  }

  .invoice-product-card-value {
    color: #6b7280;
  }

  .invoice-product-card-details {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 8px;
    margin-top: 6px;
    padding-top: 8px;
    border-top: 1px dashed #e5e7eb;
  }

  .invoice-product-card-detail-item {
    display: flex;
    flex-direction: column;
    gap: 2px;
  }

  .invoice-product-card-detail-label {
    font-size: 7pt;
    font-weight: 600;
    color: #6b7280;
    text-transform: uppercase;
  }

  .invoice-product-card-detail-value {
    font-size: 8pt;
    font-weight: 600;
    color: #1f2937;
  }

  .invoice-product-card-detail-value.discount {
    color: #ef4444;
  }

  /* Summary - Full width on mobile */
  .invoice-summary-wrapper {
    margin-bottom: 15px;
  }

  .invoice-summary-spacer {
    display: none;
  }

  .invoice-summary-cell {
    display: block;
    width: 100% !important;
  }

  .invoice-summary-table {
    width: 100%;
  }

  .invoice-summary-label,
  .invoice-summary-value,
  .invoice-summary-discount-value {
    padding: 6px 10px;
    font-size: 7.5pt;
  }

  .invoice-summary-value,
  .invoice-summary-discount-value {
    text-align: right !important;
  }

  .invoice-summary-total-label,
  .invoice-summary-total-value {
    padding: 8px 10px;
    font-size: 9pt;
  }

  .invoice-summary-total-value {
    text-align: right !important;
  }

  .invoice-summary-paid-label,
  .invoice-summary-paid-value {
    padding: 6px 10px;
    font-size: 8pt;
  }

  .invoice-summary-paid-value {
    text-align: right !important;
  }

  .invoice-summary-due-label,
  .invoice-summary-due-value {
    padding: 6px 10px;
    font-size: 8pt;
  }

  .invoice-summary-due-value {
    text-align: right !important;
  }

  /* Footer */
  .invoice-footer {
    margin-top: 15px;
    padding-top: 12px;
  }

  .invoice-footer-text p {
    font-size: 7pt;
  }

  .invoice-footer-thanks p {
    font-size: 9pt;
  }
}

/* Responsive Design - Small Mobile */
@media (max-width: 576px) {
  .action-btn {
    padding: 0.75rem 0.5rem;
    font-size: 0.75rem;
    min-width: calc(50% - 0.25rem);
  }

  .invoice-print {
    padding: 8px 10px;
    font-size: 7.5pt;
  }

  .invoice-main-title {
    font-size: 12pt;
  }

  .invoice-ref-badge {
    font-size: 8pt;
    padding: 3px 8px;
  }

  .invoice-meta-table {
    max-width: 100%;
  }

  .invoice-meta-label,
  .invoice-meta-value {
    font-size: 7pt;
  }

  .invoice-box-header {
    font-size: 8pt;
    padding: 5px 8px;
  }

  .invoice-box-content {
    padding: 8px;
  }

  .invoice-box-name {
    font-size: 9pt;
  }

  .invoice-box-details {
    font-size: 6.5pt;
  }

  /* Mobile cards on small screens */
  .invoice-products-mobile-header {
    font-size: 8pt;
    padding: 6px 10px;
  }

  .invoice-product-card {
    padding: 10px;
  }

  .invoice-product-card-header {
    margin-bottom: 8px;
    padding-bottom: 6px;
  }

  .invoice-product-card-name {
    font-size: 8.5pt;
  }

  .invoice-product-card-total {
    font-size: 9pt;
  }

  .invoice-product-card-row {
    font-size: 7pt;
  }

  .invoice-product-card-label {
    min-width: 45px;
    font-size: 6.5pt;
  }

  .invoice-product-card-details {
    gap: 6px;
    margin-top: 4px;
    padding-top: 6px;
  }

  .invoice-product-card-detail-label {
    font-size: 6.5pt;
  }

  .invoice-product-card-detail-value {
    font-size: 7.5pt;
  }

  .invoice-summary-label,
  .invoice-summary-value,
  .invoice-summary-discount-value {
    padding: 5px 8px;
    font-size: 7pt;
  }

  .invoice-summary-value,
  .invoice-summary-discount-value {
    text-align: right !important;
  }

  .invoice-summary-total-label,
  .invoice-summary-total-value {
    padding: 7px 8px;
    font-size: 8.5pt;
  }

  .invoice-summary-total-value {
    text-align: right !important;
  }

  .invoice-summary-paid-label,
  .invoice-summary-paid-value,
  .invoice-summary-due-label,
  .invoice-summary-due-value {
    padding: 5px 8px;
    font-size: 7.5pt;
  }

  .invoice-summary-paid-value,
  .invoice-summary-due-value {
    text-align: right !important;
  }
}

/* Print styles for screen preview (also used by print) */

/* Screen-only styles - hide certain elements in print */
@media screen {
  .no-print {
    display: block;
  }
  
  .invoice {
    background: white;
    padding: 20px;
    border-radius: 4px;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
  }
}

@media print {
  .no-print {
    display: none !important;
  }
}

.invoice-print {
  font-family: 'DejaVu Sans', 'Arial', sans-serif;
  font-size: 9pt;
  color: #1f2937;
  line-height: 1.4;
  padding: 15px 20px;
  max-width: 100%;
}

/* Header Section */
.invoice-header-table {
  width: 100%;
  margin-bottom: 12px;
  border-collapse: collapse;
}

.invoice-logo-cell {
  width: 30%;
  vertical-align: top;
}

.invoice-logo {
  max-height: 60px;
  max-width: 180px;
}

.invoice-title-cell {
  width: 70%;
  vertical-align: top;
  text-align: right;
}

.invoice-main-title {
  font-size: 18pt;
  font-weight: bold;
  color: #1a56db;
  margin-bottom: 6px;
  letter-spacing: 0.5px;
}

.invoice-ref-badge {
  display: inline-block;
  background: #f3f4f6;
  padding: 5px 12px;
  border-radius: 4px;
  font-size: 10pt;
  font-weight: bold;
  color: #4b5563;
  margin-bottom: 8px;
}

.invoice-meta-table {
  width: 100%;
  font-size: 8pt;
  margin-top: 6px;
  border-collapse: collapse;
}

.invoice-meta-label {
  text-align: right;
  color: #6b7280;
  font-weight: 600;
  padding: 3px;
}

.invoice-meta-value {
  text-align: right;
  color: #1f2937;
  font-weight: 500;
  padding: 3px;
}

.invoice-status-badge {
  padding: 3px 8px;
  border-radius: 3px;
  font-size: 7pt;
  font-weight: bold;
  text-transform: uppercase;
  display: inline-block;
}

.invoice-status-completed {
  background: #d1fae5;
  color: #065f46;
}

.invoice-status-pending {
  background: #fef3c7;
  color: #92400e;
}

.invoice-status-partial {
  background: #dbeafe;
  color: #1e40af;
}

.invoice-status-default {
  background: #e5e7eb;
  color: #374151;
}

/* Divider */
.invoice-divider {
  height: 2px;
  background: #1a56db;
  margin: 8px 0 10px 0;
}

/* Bill To / From Section */
.invoice-billto-table {
  width: 100%;
  margin-bottom: 12px;
  border-collapse: collapse;
}

.invoice-billto-cell {
  width: 48%;
  vertical-align: top;
}

.invoice-spacer-cell {
  width: 4%;
}

.invoice-box {
  border: 1px solid #e5e7eb;
  border-radius: 4px;
  overflow: hidden;
}

.invoice-box-header {
  background: #1a56db;
  padding: 5px 10px;
  border-bottom: 1px solid #3b82f6;
  color: #ffffff;
  font-size: 9pt;
  font-weight: bold;
  text-transform: uppercase;
  letter-spacing: 0.3px;
}

.invoice-box-content {
  padding: 8px 10px;
  background: #f9fafb;
}

.invoice-box-name {
  font-size: 10pt;
  font-weight: bold;
  color: #1f2937;
  margin-bottom: 4px;
}

.invoice-box-details {
  font-size: 7.5pt;
  color: #6b7280;
  line-height: 1.5;
}

.invoice-box-details div {
  margin-bottom: 2px;
}

.invoice-box-details strong {
  color: #1f2937;
}

/* Products Table */
.invoice-products-table {
  width: 100%;
  border-collapse: collapse;
  margin-bottom: 10px;
  border: 1px solid #e5e7eb;
}

.invoice-products-header {
  background: #1a56db;
}

.invoice-products-th-left {
  padding: 6px 5px;
  text-align: left;
  font-size: 8pt;
  font-weight: bold;
  color: #ffffff;
  text-transform: uppercase;
  border-right: 1px solid rgba(255,255,255,0.2);
}

.invoice-products-th-right {
  padding: 6px 5px;
  text-align: right;
  font-size: 8pt;
  font-weight: bold;
  color: #ffffff;
  text-transform: uppercase;
  border-right: 1px solid rgba(255,255,255,0.2);
}

.invoice-products-table thead tr th:last-child {
  border-right: none;
}

.invoice-product-name-cell {
  padding: 5px;
  vertical-align: top;
}

.invoice-product-name {
  font-weight: 600;
  font-size: 8.5pt;
  color: #1f2937;
  margin-bottom: 1px;
}

.invoice-product-code {
  font-size: 7pt;
  color: #6b7280;
}

.invoice-product-imei {
  font-size: 7pt;
  color: #3b82f6;
  margin-top: 1px;
}

.invoice-product-batches {
  margin-top: 4px;
}

.invoice-product-batches-title {
  font-size: 7pt;
  font-weight: 600;
  color: #6366f1;
  text-transform: uppercase;
  letter-spacing: 0.3px;
  margin-bottom: 2px;
}

.invoice-product-batch-chips {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}

.invoice-product-batch-chip {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 2px 6px;
  background: #eef2ff;
  border: 1px solid #c7d2fe;
  border-radius: 6px;
  font-size: 7.5pt;
  color: #1f2937;
  line-height: 1.3;
}

.invoice-product-batch-chip strong {
  color: #4338ca;
  font-weight: 600;
}

.invoice-product-batch-qty {
  color: #374151;
  font-weight: 500;
}

.invoice-product-card-batches {
  margin: 6px 0;
  padding: 6px 8px;
  background: #f8fafc;
  border-left: 3px solid #6366f1;
  border-radius: 4px;
}

.invoice-product-price-cell {
  padding: 5px;
  text-align: right;
  font-size: 8.5pt;
  color: #1f2937;
}

.invoice-product-discount-cell {
  padding: 5px;
  text-align: right;
  font-size: 8.5pt;
  color: #ef4444;
}

.invoice-product-total-cell {
  padding: 5px;
  text-align: right;
  font-size: 9pt;
  font-weight: bold;
  color: #1a56db;
}

.invoice-products-row-even {
  background: #f9fafb;
}

.invoice-products-table tbody tr {
  border-bottom: 1px solid #e5e7eb;
}

/* Summary Section */
.invoice-summary-wrapper {
  width: 100%;
  margin-bottom: 10px;
  border-collapse: collapse;
}

.invoice-summary-spacer {
  width: 58%;
}

.invoice-summary-cell {
  width: 42%;
  vertical-align: top;
}

.invoice-summary-table {
  width: 100%;
  border: 1px solid #e5e7eb;
  border-radius: 4px;
  border-collapse: collapse;
}

.invoice-summary-row {
  background: #ffffff;
  border-bottom: 1px solid #e5e7eb;
}

.invoice-summary-row-alt {
  background: #f9fafb;
  border-bottom: 1px solid #e5e7eb;
}

.invoice-summary-label {
  padding: 5px 10px;
  font-size: 8pt;
  font-weight: 600;
  color: #6b7280;
}

.invoice-summary-value {
  padding: 5px 10px;
  text-align: right !important;
  font-size: 8.5pt;
  font-weight: 600;
  color: #1f2937;
}

.invoice-summary-discount-value {
  padding: 5px 10px;
  text-align: right !important;
  font-size: 8.5pt;
  font-weight: 600;
  color: #ef4444;
}

.invoice-summary-total-row {
  background: #1a56db;
}

.invoice-summary-total-label {
  padding: 8px 10px;
  font-size: 10pt;
  font-weight: bold;
  color: #ffffff;
}

.invoice-summary-total-value {
  padding: 8px 10px;
  text-align: right !important;
  font-size: 11pt;
  font-weight: bold;
  color: #ffffff;
}

.invoice-summary-paid-row {
  background: #d1fae5;
  border-bottom: 1px solid #a7f3d0;
}

.invoice-summary-paid-label {
  padding: 6px 10px;
  font-size: 8.5pt;
  font-weight: bold;
  color: #065f46;
}

.invoice-summary-paid-value {
  padding: 6px 10px;
  text-align: right !important;
  font-size: 9pt;
  font-weight: bold;
  color: #065f46;
}

.invoice-summary-due-row {
  background: #fef3c7;
}

.invoice-summary-due-label {
  padding: 6px 10px;
  font-size: 8.5pt;
  font-weight: bold;
  color: #92400e;
}

.invoice-summary-due-value {
  padding: 6px 10px;
  text-align: right !important;
  font-size: 9pt;
  font-weight: bold;
  color: #92400e;
}

/* Footer */
.invoice-footer {
  margin-top: 15px;
  padding-top: 10px;
  border-top: 2px solid #e5e7eb;
}

.invoice-footer-text {
  padding: 8px 10px;
  background: #f9fafb;
  border-left: 3px solid #1a56db;
  border-radius: 3px;
  margin-bottom: 10px;
}

.invoice-footer-text p {
  font-size: 7.5pt;
  color: #6b7280;
  line-height: 1.5;
  margin: 0;
}

.invoice-footer-thanks {
  text-align: center;
  padding: 8px 0;
}

.invoice-footer-thanks p {
  font-size: 10pt;
  font-weight: bold;
  color: #1a56db;
  margin: 0;
  letter-spacing: 0.3px;
}
</style>

<!-- Non-scoped styles for htmlToPaper - these will be copied to print window -->
<style>
/* Base invoice styles for print window */
#print_Invoice {
  font-family: 'DejaVu Sans', 'Arial', sans-serif;
}

.invoice-print {
  font-family: 'DejaVu Sans', 'Arial', sans-serif;
  font-size: 9pt;
  color: #1f2937;
  line-height: 1.4;
  padding: 15px 20px;
  max-width: 100%;
}

/* Header Section */
.invoice-header-table {
  width: 100%;
  margin-bottom: 12px;
  border-collapse: collapse;
}

.invoice-logo-cell {
  width: 30%;
  vertical-align: top;
}

.invoice-logo {
  max-height: 60px;
  max-width: 180px;
}

.invoice-title-cell {
  width: 70%;
  vertical-align: top;
  text-align: right;
}

.invoice-main-title {
  font-size: 18pt;
  font-weight: bold;
  color: #1a56db;
  margin-bottom: 6px;
  letter-spacing: 0.5px;
}

.invoice-ref-badge {
  display: inline-block;
  background: #f3f4f6;
  padding: 5px 12px;
  border-radius: 4px;
  font-size: 10pt;
  font-weight: bold;
  color: #4b5563;
  margin-bottom: 8px;
}

.invoice-meta-table {
  width: 100%;
  font-size: 8pt;
  margin-top: 6px;
  border-collapse: collapse;
}

.invoice-meta-label {
  text-align: right;
  color: #6b7280;
  font-weight: 600;
  padding: 3px;
}

.invoice-meta-value {
  text-align: right;
  color: #1f2937;
  font-weight: 500;
  padding: 3px;
}

.invoice-status-badge {
  padding: 3px 8px;
  border-radius: 3px;
  font-size: 7pt;
  font-weight: bold;
  text-transform: uppercase;
  display: inline-block;
}

.invoice-status-completed {
  background: #d1fae5;
  color: #065f46;
}

.invoice-status-pending {
  background: #fef3c7;
  color: #92400e;
}

.invoice-status-partial {
  background: #dbeafe;
  color: #1e40af;
}

.invoice-status-default {
  background: #e5e7eb;
  color: #374151;
}

.invoice-divider {
  height: 2px;
  background: #1a56db;
  margin: 8px 0 10px 0;
}

/* Bill To / From Section */
.invoice-billto-table {
  width: 100%;
  margin-bottom: 12px;
  border-collapse: collapse;
}

.invoice-billto-cell {
  width: 48%;
  vertical-align: top;
}

.invoice-spacer-cell {
  width: 4%;
}

.invoice-box {
  border: 1px solid #e5e7eb;
  border-radius: 4px;
  overflow: hidden;
}

.invoice-box-header {
  background: #1a56db;
  padding: 5px 10px;
  border-bottom: 1px solid #3b82f6;
  color: #ffffff;
  font-size: 9pt;
  font-weight: bold;
  text-transform: uppercase;
  letter-spacing: 0.3px;
}

.invoice-box-content {
  padding: 8px 10px;
  background: #f9fafb;
}

.invoice-box-name {
  font-size: 10pt;
  font-weight: bold;
  color: #1f2937;
  margin-bottom: 4px;
}

.invoice-box-details {
  font-size: 7.5pt;
  color: #6b7280;
  line-height: 1.5;
}

.invoice-box-details div {
  margin-bottom: 2px;
}

.invoice-box-details strong {
  color: #1f2937;
}

/* Products Table */
.invoice-products-table {
  width: 100%;
  border-collapse: collapse;
  margin-bottom: 10px;
  border: 1px solid #e5e7eb;
}

.invoice-products-header {
  background: #1a56db;
}

.invoice-products-th-left {
  padding: 6px 5px;
  text-align: left;
  font-size: 8pt;
  font-weight: bold;
  color: #ffffff;
  text-transform: uppercase;
  border-right: 1px solid rgba(255,255,255,0.2);
}

.invoice-products-th-right {
  padding: 6px 5px;
  text-align: right;
  font-size: 8pt;
  font-weight: bold;
  color: #ffffff;
  text-transform: uppercase;
  border-right: 1px solid rgba(255,255,255,0.2);
}

.invoice-products-table thead tr th:last-child {
  border-right: none;
}

.invoice-product-name-cell {
  padding: 5px;
  vertical-align: top;
}

.invoice-product-name {
  font-weight: 600;
  font-size: 8.5pt;
  color: #1f2937;
  margin-bottom: 1px;
}

.invoice-product-code {
  font-size: 7pt;
  color: #6b7280;
}

.invoice-product-imei {
  font-size: 7pt;
  color: #3b82f6;
  margin-top: 1px;
}

.invoice-product-batches {
  margin-top: 4px;
}

.invoice-product-batches-title {
  font-size: 7pt;
  font-weight: 600;
  color: #6366f1;
  text-transform: uppercase;
  letter-spacing: 0.3px;
  margin-bottom: 2px;
}

.invoice-product-batch-chips {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}

.invoice-product-batch-chip {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 2px 6px;
  background: #eef2ff;
  border: 1px solid #c7d2fe;
  border-radius: 6px;
  font-size: 7.5pt;
  color: #1f2937;
  line-height: 1.3;
}

.invoice-product-batch-chip strong {
  color: #4338ca;
  font-weight: 600;
}

.invoice-product-batch-qty {
  color: #374151;
  font-weight: 500;
}

.invoice-product-card-batches {
  margin: 6px 0;
  padding: 6px 8px;
  background: #f8fafc;
  border-left: 3px solid #6366f1;
  border-radius: 4px;
}

.invoice-product-price-cell {
  padding: 5px;
  text-align: right;
  font-size: 8.5pt;
  color: #1f2937;
}

.invoice-product-discount-cell {
  padding: 5px;
  text-align: right;
  font-size: 8.5pt;
  color: #ef4444;
}

.invoice-product-total-cell {
  padding: 5px;
  text-align: right;
  font-size: 9pt;
  font-weight: bold;
  color: #1a56db;
}

.invoice-products-row-even {
  background: #f9fafb;
}

.invoice-products-table tbody tr {
  border-bottom: 1px solid #e5e7eb;
}

/* Summary Section */
.invoice-summary-wrapper {
  width: 100%;
  margin-bottom: 10px;
  border-collapse: collapse;
}

.invoice-summary-spacer {
  width: 58%;
}

.invoice-summary-cell {
  width: 42%;
  vertical-align: top;
}

.invoice-summary-table {
  width: 100%;
  border: 1px solid #e5e7eb;
  border-radius: 4px;
  border-collapse: collapse;
}

.invoice-summary-row {
  background: #ffffff;
  border-bottom: 1px solid #e5e7eb;
}

.invoice-summary-row-alt {
  background: #f9fafb;
  border-bottom: 1px solid #e5e7eb;
}

.invoice-summary-label {
  padding: 5px 10px;
  font-size: 8pt;
  font-weight: 600;
  color: #6b7280;
}

.invoice-summary-value {
  padding: 5px 10px;
  text-align: right !important;
  font-size: 8.5pt;
  font-weight: 600;
  color: #1f2937;
}

.invoice-summary-discount-value {
  padding: 5px 10px;
  text-align: right !important;
  font-size: 8.5pt;
  font-weight: 600;
  color: #ef4444;
}

.invoice-summary-total-row {
  background: #1a56db;
}

.invoice-summary-total-label {
  padding: 8px 10px;
  font-size: 10pt;
  font-weight: bold;
  color: #ffffff;
}

.invoice-summary-total-value {
  padding: 8px 10px;
  text-align: right !important;
  font-size: 11pt;
  font-weight: bold;
  color: #ffffff;
}

.invoice-summary-paid-row {
  background: #d1fae5;
  border-bottom: 1px solid #a7f3d0;
}

.invoice-summary-paid-label {
  padding: 6px 10px;
  font-size: 8.5pt;
  font-weight: bold;
  color: #065f46;
}

.invoice-summary-paid-value {
  padding: 6px 10px;
  text-align: right !important;
  font-size: 9pt;
  font-weight: bold;
  color: #065f46;
}

.invoice-summary-due-row {
  background: #fef3c7;
}

.invoice-summary-due-label {
  padding: 6px 10px;
  font-size: 8.5pt;
  font-weight: bold;
  color: #92400e;
}

.invoice-summary-due-value {
  padding: 6px 10px;
  text-align: right !important;
  font-size: 9pt;
  font-weight: bold;
  color: #92400e;
}

/* Footer */
.invoice-footer {
  margin-top: 15px;
  padding-top: 10px;
  border-top: 2px solid #e5e7eb;
}

.invoice-footer-text {
  padding: 8px 10px;
  background: #f9fafb;
  border-left: 3px solid #1a56db;
  border-radius: 3px;
  margin-bottom: 10px;
}

.invoice-footer-text p {
  font-size: 7.5pt;
  color: #6b7280;
  line-height: 1.5;
  margin: 0;
}

.invoice-footer-thanks {
  text-align: center;
  padding: 8px 0;
}

.invoice-footer-thanks p {
  font-size: 10pt;
  font-weight: bold;
  color: #1a56db;
  margin: 0;
  letter-spacing: 0.3px;
}

@media print {
  @page {
    size: A4;
    margin: 10mm 15mm;
  }
  
  * {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
  }
  
  body {
    font-family: 'DejaVu Sans', 'Arial', sans-serif;
    font-size: 9pt;
    color: #1f2937;
    line-height: 1.4;
    padding: 15px 20px;
    max-width: 100%;
    background: white;
  }
  
  /* Hide everything except the invoice */
  body > *:not(#print_Invoice) {
    display: none !important;
  }
  
  #print_Invoice {
    position: relative;
    width: 100%;
    margin: 0;
    padding: 0;
    background: white;
    display: block !important;
  }
  
  .invoice-print {
    padding: 15px 20px;
    max-width: 100%;
    font-size: 9pt;
    background: white;
    color: #1f2937;
  }
  
  /* Hide non-printable elements */
  .no-print {
    display: none !important;
  }
  
  /* Ensure colors print */
  .invoice-logo,
  .invoice-status-badge,
  .invoice-box-header,
  .invoice-products-header,
  .invoice-summary-total-row,
  .invoice-summary-paid-row,
  .invoice-summary-due-row {
    -webkit-print-color-adjust: exact !important;
    print-color-adjust: exact !important;
  }
  
  /* Prevent page breaks */
  .invoice-header-table,
  .invoice-billto-table,
  .invoice-products-table,
  .invoice-summary-wrapper,
  .invoice-summary-table {
    page-break-inside: avoid;
  }
  
  .invoice-box,
  .invoice-summary-table tr {
    page-break-inside: avoid;
  }
}
</style>
