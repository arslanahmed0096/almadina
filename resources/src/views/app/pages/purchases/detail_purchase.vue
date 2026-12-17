<template>
  <div class="main-content">
    <breadcumb class="no-print" page="Purchase Details" :folder="$t('ListPurchases')"/>
    <div v-if="isLoading" class="loading_page spinner spinner-primary mr-3 no-print"></div>

    <b-card v-if="!isLoading" class="print-card">
      <b-row class="no-print">
        <b-col md="12" class="mb-4">
          <div class="action-buttons-wrapper">
            <!-- Navigation Actions Group -->
            <div class="button-group navigation-actions">
              <router-link
                :to="{ name: 'index_purchases' }"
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
                v-if="currentUserPermissions && currentUserPermissions.includes('Purchases_edit') && purchase.purchase_has_return == 'no'"
                title="Edit"
                class="action-btn btn-edit"
                :to="{ name:'edit_purchase', params: { id: $route.params.id } }"
              >
                <lucide-icon name="pencil" />
                <span>{{$t('EditPurchase')}}</span>
              </router-link>

              <button
                v-if="currentUserPermissions && currentUserPermissions.includes('Purchases_delete') && purchase.purchase_has_return == 'no'"
                @click="Delete_Purchase()"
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
              <button @click="Purchase_SMS()" class="action-btn btn-sms" title="Send SMS">
                <lucide-icon name="message-square" />
                <span>SMS</span>
              </button>
            </div>

            <!-- Export & Print Actions Group -->
            <div class="button-group export-actions">
              <button @click="Print_Purchase_PDF()" class="action-btn btn-pdf" title="Download PDF">
                <lucide-icon name="file-text" />
                <span>PDF</span>
              </button>
              <button @click="print()" class="action-btn btn-print" title="Print">
                <lucide-icon name="receipt" />
                <span>{{$t('print')}}</span>
              </button>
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
                <div class="invoice-main-title">PURCHASE DETAILS</div>
                <div class="invoice-ref-badge">{{purchase.Ref}}</div>
                <table class="invoice-meta-table">
                  <tr>
                    <td class="invoice-meta-label">Date:</td>
                    <td class="invoice-meta-value">{{formatDisplayDate(purchase.date)}}</td>
                  </tr>
                  <tr>
                    <td class="invoice-meta-label">Purchase #:</td>
                    <td class="invoice-meta-value">{{purchase.Ref}}</td>
                  </tr>
                  <tr v-if="purchase.purchase_order_number">
                    <td class="invoice-meta-label">Purchase Order #:</td>
                    <td class="invoice-meta-value">{{purchase.purchase_order_number}}</td>
                  </tr>
                  <tr v-if="purchase.gate_pass_number">
                    <td class="invoice-meta-label">Gate Pass #:</td>
                    <td class="invoice-meta-value">{{purchase.gate_pass_number}}</td>
                  </tr>
                  <tr v-if="purchase.sales_tax_invoice_no">
                    <td class="invoice-meta-label">Sales Tax Invoice #:</td>
                    <td class="invoice-meta-value">{{purchase.sales_tax_invoice_no}}</td>
                  </tr>
                  <tr>
                    <td class="invoice-meta-label">Status:</td>
                    <td class="invoice-meta-value">
                      <span :class="getStatusBadgeClass(purchase.statut)">{{purchase.statut}}</span>
                    </td>
                  </tr>
                  <tr>
                    <td class="invoice-meta-label">Payment:</td>
                    <td class="invoice-meta-value">
                      <span :class="getPaymentBadgeClass(purchase.payment_status)">{{purchase.payment_status}}</span>
                    </td>
                  </tr>
                  <tr v-if="purchase.payment_due_date">
                    <td class="invoice-meta-label">Payment Due Date:</td>
                    <td class="invoice-meta-value">{{formatDisplayDate(purchase.payment_due_date)}} ({{purchase.payment_due_days}} days)</td>
                  </tr>
                </table>
              </td>
            </tr>
          </table>

          <!-- Divider -->
          <div class="invoice-divider"></div>

          <!-- Supplier & Company Info Section -->
          <table class="invoice-billto-table">
            <tr>
              <td class="invoice-billto-cell">
                <div class="invoice-box">
                  <div class="invoice-box-header">SUPPLIER INFO</div>
                  <div class="invoice-box-content">
                    <div class="invoice-box-name">{{purchase.supplier_name}}</div>
                    <div class="invoice-box-details">
                      <div><strong>Phone:</strong> {{purchase.supplier_phone}}</div>
                      <div><strong>Email:</strong> {{purchase.supplier_email}}</div>
                      <div><strong>Address:</strong> {{purchase.supplier_adr}}</div>
                      <div v-if="purchase.supplier_tax"><strong>Tax #:</strong> {{purchase.supplier_tax}}</div>
                    </div>
                  </div>
                </div>
              </td>
              <td class="invoice-spacer-cell"></td>
              <td class="invoice-billto-cell">
                <div class="invoice-box">
                  <div class="invoice-box-header">COMPANY INFO</div>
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
                <th class="invoice-products-th-right">RP PRICE (PER ITEM)</th>
                <th class="invoice-products-th-right">TOTAL RP PRICE</th>
                <th class="invoice-products-th-right">GST TAX</th>
                <th class="invoice-products-th-right">DISC</th>
                <th class="invoice-products-th-right">WHT TAX</th>
                <th class="invoice-products-th-right">QTY</th>
                <th class="invoice-products-th-right">INVOICE PRICE (PER ITEM)</th>
                <th class="invoice-products-th-right">TOTAL</th>
              </tr>
            </thead>
            <tbody>
              <template v-for="(detail, index) in details">
                <tr :key="'d-' + index" :class="{'invoice-products-row-even': index % 2 === 1}">
                  <td class="invoice-product-name-cell">
                    <div class="invoice-product-name">{{detail.name}}</div>
                    <div class="invoice-product-code">Code: {{detail.code}}</div>
                    <div v-if="detail.is_imei && detail.imei_number !== null" class="invoice-product-imei">SN: {{detail.imei_number}}</div>
                  </td>
                  <td class="invoice-product-price-cell">{{ formatPriceDisplay(detail.company_rb_price, 2) }}</td>
                  <td class="invoice-product-price-cell">{{ formatPriceDisplay(detail.company_rb_price * detail.quantity, 2) }}</td>
                  <td class="invoice-product-price-cell">
                    <div>{{ formatPriceDisplay(detail.gst_tax, 2) }}</div>
                    <div class="invoice-product-tax-rate">GST ({{ formatNumber(detail.gst_rate, 2) }}%)</div>
                  </td>
                  <td class="invoice-product-discount-cell">
                    <div>{{ formatPriceDisplay(detail.DiscountNet, 2) }}</div>
                    <div class="invoice-product-discount-type">{{ discountTypeLabel(detail) }}</div>
                  </td>
                  <td class="invoice-product-price-cell">
                    <div>{{ formatPriceDisplay(detail.wht_tax, 2) }}</div>
                    <div class="invoice-product-tax-rate">WHT ({{ formatNumber(detail.wht_rate, 2) }}%)</div>
                  </td>
                  <td class="invoice-product-price-cell">{{formatNumber(detail.quantity,2)}} {{detail.unit_purchase}}</td>
                  <td class="invoice-product-price-cell">{{ formatPriceDisplay(invoicePricePerItem(detail), 2) }}</td>
                  <td class="invoice-product-total-cell">{{ formatPriceDisplay(detail.total, 2) }}</td>
                </tr>
                <tr
                  v-if="detail.batches && detail.batches.length"
                  :key="'b-' + index"
                  class="invoice-batches-row"
                >
                  <td colspan="9" style="padding: 0; background: #ffffff;">
                    <div
                      style="
                        margin: 6px 8px 10px 8px;
                        border: 1px solid #e0e7ff;
                        border-radius: 6px;
                        overflow: hidden;
                        background: linear-gradient(180deg, #f8faff 0%, #ffffff 100%);
                      "
                    >
                      <div
                        style="
                          display: flex;
                          align-items: center;
                          justify-content: space-between;
                          padding: 6px 12px;
                          background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%);
                          color: #fff;
                        "
                      >
                        <div style="display: flex; align-items: center; gap: 8px;">
                          <lucide-icon name="package" style="font-size: 12pt;" />
                          <span style="font-size: 8.5pt; font-weight: 700; letter-spacing: 0.3px; text-transform: uppercase;">
                            {{ $t('Batches') || 'Batches' }}
                          </span>
                        </div>
                        <span
                          style="
                            font-size: 7.5pt;
                            font-weight: 600;
                            background: rgba(255,255,255,0.22);
                            padding: 2px 10px;
                            border-radius: 10px;
                          "
                        >
                          {{ detail.batches.length }} {{ $t('items') || 'items' }}
                        </span>
                      </div>
                      <table style="width: 100%; border-collapse: collapse; font-size: 8pt;">
                        <thead>
                          <tr style="background: #eef2ff;">
                            <th style="padding: 6px 10px; text-align: left; color: #3730a3; font-weight: 700; text-transform: uppercase; font-size: 7pt; letter-spacing: 0.3px;">
                              {{ $t('Batch_No') || 'Batch No' }}
                            </th>
                            <th style="padding: 6px 10px; text-align: left; color: #3730a3; font-weight: 700; text-transform: uppercase; font-size: 7pt; letter-spacing: 0.3px;">
                              {{ $t('Mfg_Date') || 'Mfg Date' }}
                            </th>
                            <th style="padding: 6px 10px; text-align: left; color: #3730a3; font-weight: 700; text-transform: uppercase; font-size: 7pt; letter-spacing: 0.3px;">
                              {{ $t('Expiry_Date') || 'Expiry Date' }}
                            </th>
                            <th style="padding: 6px 10px; text-align: right; color: #3730a3; font-weight: 700; text-transform: uppercase; font-size: 7pt; letter-spacing: 0.3px;">
                              {{ $t('Quantity') }}
                            </th>
                            <th style="padding: 6px 10px; text-align: right; color: #3730a3; font-weight: 700; text-transform: uppercase; font-size: 7pt; letter-spacing: 0.3px;">
                              {{ $t('Cost') }}
                            </th>
                          </tr>
                        </thead>
                        <tbody>
                          <tr
                            v-for="(b, bIdx) in detail.batches"
                            :key="'b-' + index + '-' + bIdx"
                            :style="{ background: bIdx % 2 === 1 ? '#f8faff' : '#ffffff', borderTop: '1px solid #e0e7ff' }"
                          >
                            <td style="padding: 6px 10px; font-weight: 600; color: #1f2937;">
                              <span v-if="b.batch_no">{{ b.batch_no }}</span>
                              <span v-else style="color: #9ca3af; font-style: italic;">—</span>
                            </td>
                            <td style="padding: 6px 10px; color: #374151;">
                              <span v-if="b.mfg_date">{{ formatDisplayDate(b.mfg_date) }}</span>
                              <span v-else style="color: #9ca3af;">—</span>
                            </td>
                            <td style="padding: 6px 10px;">
                              <span
                                v-if="b.expiry_date"
                                :style="{
                                  display: 'inline-block',
                                  padding: '2px 8px',
                                  borderRadius: '10px',
                                  fontSize: '7.5pt',
                                  fontWeight: 600,
                                  background: isExpired(b.expiry_date) ? '#fee2e2' : (isNearExpiry(b.expiry_date) ? '#fef3c7' : '#d1fae5'),
                                  color: isExpired(b.expiry_date) ? '#991b1b' : (isNearExpiry(b.expiry_date) ? '#92400e' : '#065f46'),
                                }"
                              >
                                {{ formatDisplayDate(b.expiry_date) }}
                              </span>
                              <span v-else style="color: #9ca3af;">—</span>
                            </td>
                            <td style="padding: 6px 10px; text-align: right; color: #1f2937; font-weight: 600;">
                              {{ formatNumber(b.qty, 2) }} {{ detail.unit_purchase }}
                            </td>
                            <td style="padding: 6px 10px; text-align: right; color: #4f46e5; font-weight: 600;">
                              {{ formatPriceDisplay(b.unit_cost, 2) }}
                            </td>
                          </tr>
                        </tbody>
                      </table>
                    </div>
                  </td>
                </tr>
              </template>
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
                <div class="invoice-product-card-name">{{detail.name}}</div>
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
                <div class="invoice-product-card-details">
                  <div class="invoice-product-card-detail-item">
                    <span class="invoice-product-card-detail-label">RP Price (Per Item):</span>
                    <span class="invoice-product-card-detail-value">{{ formatPriceDisplay(detail.company_rb_price, 2) }}</span>
                  </div>
                  <div class="invoice-product-card-detail-item">
                    <span class="invoice-product-card-detail-label">Total RP Price:</span>
                    <span class="invoice-product-card-detail-value">{{ formatPriceDisplay(detail.company_rb_price * detail.quantity, 2) }}</span>
                  </div>
                  <div class="invoice-product-card-detail-item">
                    <span class="invoice-product-card-detail-label">GST Tax ({{ formatNumber(detail.gst_rate, 2) }}%):</span>
                    <span class="invoice-product-card-detail-value">{{ formatPriceDisplay(detail.gst_tax, 2) }}</span>
                  </div>
                  <div class="invoice-product-card-detail-item">
                    <span class="invoice-product-card-detail-label">Disc ({{ discountTypeLabel(detail) }}):</span>
                    <span class="invoice-product-card-detail-value discount">{{ formatPriceDisplay(detail.DiscountNet, 2) }}</span>
                  </div>
                  <div class="invoice-product-card-detail-item">
                    <span class="invoice-product-card-detail-label">WHT Tax ({{ formatNumber(detail.wht_rate, 2) }}%):</span>
                    <span class="invoice-product-card-detail-value">{{ formatPriceDisplay(detail.wht_tax, 2) }}</span>
                  </div>
                  <div class="invoice-product-card-detail-item">
                    <span class="invoice-product-card-detail-label">Qty:</span>
                    <span class="invoice-product-card-detail-value">{{formatNumber(detail.quantity,2)}} {{detail.unit_purchase}}</span>
                  </div>
                  <div class="invoice-product-card-detail-item">
                    <span class="invoice-product-card-detail-label">Invoice Price (Per Item):</span>
                    <span class="invoice-product-card-detail-value">{{ formatPriceDisplay(invoicePricePerItem(detail), 2) }}</span>
                  </div>
                </div>
                <div
                  v-if="detail.batches && detail.batches.length"
                  style="
                    margin-top: 10px;
                    border: 1px solid #e0e7ff;
                    border-radius: 6px;
                    overflow: hidden;
                    background: #f8faff;
                  "
                >
                  <div
                    style="
                      display: flex;
                      align-items: center;
                      justify-content: space-between;
                      padding: 6px 10px;
                      background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%);
                      color: #fff;
                    "
                  >
                    <div style="display: flex; align-items: center; gap: 6px;">
                      <lucide-icon name="package" style="font-size: 10pt;" />
                      <span style="font-size: 7.5pt; font-weight: 700; text-transform: uppercase; letter-spacing: 0.3px;">
                        {{ $t('Batches') || 'Batches' }}
                      </span>
                    </div>
                    <span
                      style="
                        font-size: 7pt;
                        font-weight: 600;
                        background: rgba(255,255,255,0.22);
                        padding: 2px 8px;
                        border-radius: 10px;
                      "
                    >{{ detail.batches.length }}</span>
                  </div>
                  <div style="padding: 6px;">
                    <div
                      v-for="(b, bIdx) in detail.batches"
                      :key="'mb-' + index + '-' + bIdx"
                      :style="{
                        background: '#ffffff',
                        border: '1px solid #e5e7eb',
                        borderRadius: '4px',
                        padding: '8px',
                        marginBottom: bIdx === detail.batches.length - 1 ? '0' : '6px',
                      }"
                    >
                      <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                        <div style="font-weight: 700; font-size: 8pt; color: #1f2937;">
                          <span v-if="b.batch_no">{{ b.batch_no }}</span>
                          <span v-else style="color: #9ca3af; font-style: italic;">—</span>
                        </div>
                        <span
                          v-if="b.expiry_date"
                          :style="{
                            display: 'inline-block',
                            padding: '2px 8px',
                            borderRadius: '10px',
                            fontSize: '7pt',
                            fontWeight: 600,
                            background: isExpired(b.expiry_date) ? '#fee2e2' : (isNearExpiry(b.expiry_date) ? '#fef3c7' : '#d1fae5'),
                            color: isExpired(b.expiry_date) ? '#991b1b' : (isNearExpiry(b.expiry_date) ? '#92400e' : '#065f46'),
                          }"
                        >
                          {{ formatDisplayDate(b.expiry_date) }}
                        </span>
                      </div>
                      <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 6px; font-size: 7pt;">
                        <div>
                          <div style="color: #6b7280; font-weight: 600; text-transform: uppercase; font-size: 6.5pt;">
                            {{ $t('Mfg_Date') || 'Mfg' }}
                          </div>
                          <div style="color: #1f2937; font-weight: 600; margin-top: 2px;">
                            <span v-if="b.mfg_date">{{ formatDisplayDate(b.mfg_date) }}</span>
                            <span v-else style="color: #9ca3af;">—</span>
                          </div>
                        </div>
                        <div>
                          <div style="color: #6b7280; font-weight: 600; text-transform: uppercase; font-size: 6.5pt;">
                            {{ $t('Quantity') }}
                          </div>
                          <div style="color: #1f2937; font-weight: 600; margin-top: 2px;">
                            {{ formatNumber(b.qty, 2) }} {{ detail.unit_purchase }}
                          </div>
                        </div>
                        <div>
                          <div style="color: #6b7280; font-weight: 600; text-transform: uppercase; font-size: 6.5pt;">
                            {{ $t('Cost') }}
                          </div>
                          <div style="color: #4f46e5; font-weight: 700; margin-top: 2px;">
                            {{ formatPriceDisplay(b.unit_cost, 2) }}
                          </div>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- Summary Section (3-Column Split: Purchase Summary | On-Invoice Discounts | Further Discounts) -->
          <b-row class="mt-3 mb-2">
            <!-- Section 1: Purchase Summary -->
            <b-col lg="4" md="4" sm="12" class="mb-3 mb-md-0">
              <div class="p-3 rounded border h-100" style="border-color: #e2e8f0 !important; background: #ffffff;">
                <h6 class="font-weight-bold mb-2 pb-2 border-bottom" style="color: #1e293b; font-size: 0.9rem;">
                  Purchase Summary
                </h6>
                <table class="invoice-summary-table" style="width: 100%;">
                  <tr class="invoice-summary-row">
                    <td class="invoice-summary-label">Total Quantity:</td>
                    <td class="invoice-summary-value">{{ formatNumber(totalQuantity, 2) }}</td>
                  </tr>
                  <tr class="invoice-summary-row-alt">
                    <td class="invoice-summary-label">Total RP Price:</td>
                    <td class="invoice-summary-value">{{ formatPriceWithSymbol(currentUser.currency, purchaseSummary.totalRpPrice, 2) }}</td>
                  </tr>
                  <tr class="invoice-summary-row">
                    <td class="invoice-summary-label">Total Trade Discount:</td>
                    <td class="invoice-summary-discount-value">- {{ formatPriceWithSymbol(currentUser.currency, purchaseSummary.totalTradeDiscount, 2) }}</td>
                  </tr>
                  <tr class="invoice-summary-row-alt">
                    <td class="invoice-summary-label">Net Value Without Tax:</td>
                    <td class="invoice-summary-value">{{ formatPriceWithSymbol(currentUser.currency, purchaseSummary.netValueWithoutTax, 2) }}</td>
                  </tr>
                  <tr class="invoice-summary-row">
                    <td class="invoice-summary-label">Total GST Tax:</td>
                    <td class="invoice-summary-value">{{ formatPriceWithSymbol(currentUser.currency, purchaseSummary.totalGst, 2) }}</td>
                  </tr>
                  <tr class="invoice-summary-row-alt">
                    <td class="invoice-summary-label">Total Value With Tax:</td>
                    <td class="invoice-summary-value">{{ formatPriceWithSymbol(currentUser.currency, purchaseSummary.totalValueWithTax, 2) }}</td>
                  </tr>
                  <tr class="invoice-summary-row">
                    <td class="invoice-summary-label">Total WHT Tax:</td>
                    <td class="invoice-summary-value">{{ formatPriceWithSymbol(currentUser.currency, purchaseSummary.totalWht, 2) }}</td>
                  </tr>
                  <tr v-for="tax in otherTaxSummary" :key="tax.code" class="invoice-summary-row-alt">
                    <td class="invoice-summary-label">{{ tax.name }} ({{ tax.code }}):</td>
                    <td class="invoice-summary-value">
                      {{ tax.behavior === 'deductive' ? '- ' : '' }}{{ formatPriceWithSymbol(currentUser.currency, tax.amount, 2) }}
                    </td>
                  </tr>
                  <tr class="invoice-summary-row-alt">
                    <td class="invoice-summary-label">Invoice Total:</td>
                    <td class="invoice-summary-value">{{ formatPriceWithSymbol(currentUser.currency, invoiceSubtotal, 2) }}</td>
                  </tr>
                  <tr class="invoice-summary-row">
                    <td class="invoice-summary-label">Order Discount:</td>
                    <td class="invoice-summary-discount-value">- {{ formatPriceWithSymbol(currentUser.currency, purchase.discount, 2) }}</td>
                  </tr>
                  <tr class="invoice-summary-row-alt">
                    <td class="invoice-summary-label">Shipping:</td>
                    <td class="invoice-summary-value">{{ formatPriceWithSymbol(currentUser.currency, purchase.shipping, 2) }}</td>
                  </tr>
                  <tr class="invoice-summary-total-row">
                    <td class="invoice-summary-total-label">TOTAL:</td>
                    <td class="invoice-summary-total-value">{{ formatPriceWithSymbol(currentUser.currency, purchase.GrandTotal, 2) }}</td>
                  </tr>
                  <tr class="invoice-summary-paid-row">
                    <td class="invoice-summary-paid-label">Paid Amount:</td>
                    <td class="invoice-summary-paid-value">{{ formatPriceWithSymbol(currentUser.currency, purchase.paid_amount, 2) }}</td>
                  </tr>
                  <tr class="invoice-summary-due-row">
                    <td class="invoice-summary-due-label">Amount Due:</td>
                    <td class="invoice-summary-due-value">{{ formatPriceWithSymbol(currentUser.currency, purchase.due, 2) }}</td>
                  </tr>
                </table>
              </div>
            </b-col>

            <!-- Section 2: On-Invoice Discounts -->
            <b-col lg="4" md="4" sm="12" class="mb-3 mb-md-0">
              <div class="p-3 rounded border h-100 d-flex flex-column" style="border-color: #e2e8f0 !important; background: #ffffff;">
                <h6 class="font-weight-bold mb-2 pb-2 border-bottom" style="color: #1e293b; font-size: 0.9rem;">
                  On-Invoice Discounts
                </h6>
                <div class="flex-grow-1">
                  <div v-if="!onInvoiceDiscountBreakdown.length" class="text-muted small py-3 text-center">
                    No on-invoice discounts applied.
                  </div>
                  <table v-else class="invoice-summary-table" style="width: 100%;">
                    <tr v-for="(item, idx) in onInvoiceDiscountBreakdown" :key="'oi-det-' + idx" :class="idx % 2 === 0 ? 'invoice-summary-row' : 'invoice-summary-row-alt'">
                      <td class="invoice-summary-label">{{ item.name }}:</td>
                      <td class="invoice-summary-value font-weight-bold">{{ formatPriceWithSymbol(currentUser.currency, item.amount, 2) }}</td>
                    </tr>
                  </table>
                </div>
                <table class="invoice-summary-table mt-2 border-top" style="width: 100%;">
                  <tr class="invoice-summary-row">
                    <td class="invoice-summary-label font-weight-bold" style="color: #1e293b;">Total On-Invoice Discount:</td>
                    <td class="invoice-summary-value font-weight-bold text-primary">{{ formatPriceWithSymbol(currentUser.currency, purchaseSummary.totalTradeDiscount, 2) }}</td>
                  </tr>
                </table>
              </div>
            </b-col>

            <!-- Section 3: Further Discounts (Receivable) -->
            <b-col lg="4" md="4" sm="12">
              <div class="p-3 rounded border h-100 d-flex flex-column" style="border-color: #e2e8f0 !important; background: #ffffff;">
                <h6 class="font-weight-bold mb-2 pb-2 border-bottom" style="color: #1e293b; font-size: 0.9rem;">
                  Further Discounts (Receivable)
                </h6>
                <div class="flex-grow-1">
                  <div v-if="!furtherDiscountBreakdown.length" class="text-muted small py-3 text-center">
                    No further discounts applied.
                  </div>
                  <table v-else class="invoice-summary-table" style="width: 100%;">
                    <tr v-for="(item, idx) in furtherDiscountBreakdown" :key="'fd-det-' + idx" :class="idx % 2 === 0 ? 'invoice-summary-row' : 'invoice-summary-row-alt'">
                      <td class="invoice-summary-label">
                        <div>{{ item.name }}</div>
                        <small v-if="item.conditionLabel" class="text-muted d-block" style="font-weight: 400;">{{ item.conditionLabel }}</small>
                      </td>
                      <td class="invoice-summary-value font-weight-bold text-primary align-middle">{{ formatPriceWithSymbol(currentUser.currency, item.amount, 2) }}</td>
                    </tr>
                  </table>
                </div>
                <table class="invoice-summary-table mt-2 border-top" style="width: 100%;">
                  <tr class="invoice-summary-row">
                    <td class="invoice-summary-label font-weight-bold text-primary">Pending Further Discount:</td>
                    <td class="invoice-summary-value font-weight-bold text-primary">{{ formatPriceWithSymbol(currentUser.currency, totalFurtherDiscount, 2) }}</td>
                  </tr>
                  <tr class="invoice-summary-row-alt">
                    <td class="invoice-summary-label font-weight-bold text-success">After Further Discount:</td>
                    <td class="invoice-summary-value font-weight-bold" :class="totalFurtherDiscount > 0 ? 'text-success' : 'text-muted'">
                      <template v-if="totalFurtherDiscount > 0">
                        {{ formatPriceWithSymbol(currentUser.currency, Math.max(0, (Number(purchase.GrandTotal) || 0) - totalFurtherDiscount), 2) }}
                      </template>
                      <template v-else>—</template>
                    </td>
                  </tr>
                </table>
              </div>
            </b-col>
          </b-row>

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
    ...mapGetters("config", ["getPrimaryColor"]),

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
    purchaseSummary() {
      const details = Array.isArray(this.details) ? this.details : [];
      const summary = details.reduce((totals, detail) => {
        const quantity = Number(detail && detail.quantity) || 0;
        totals.totalRpPrice += (Number(detail && detail.company_rb_price) || 0) * quantity;
        totals.totalTradeDiscount += (Number(detail && detail.DiscountNet) || 0) * quantity;
        totals.totalGst += Number(detail && detail.gst_tax) || 0;
        totals.totalWht += Number(detail && detail.wht_tax) || 0;
        return totals;
      }, {
        totalRpPrice: 0,
        totalTradeDiscount: 0,
        totalGst: 0,
        totalWht: 0
      });
      summary.netValueWithoutTax = summary.totalRpPrice - summary.totalTradeDiscount;
      summary.totalValueWithTax = summary.netValueWithoutTax + summary.totalGst;
      return summary;
    },
    otherTaxSummary() {
      return (this.tax_summary || []).filter(tax => !["GST", "WHT"].includes(String(tax.code || "").toUpperCase()));
    },
    onInvoiceDiscountBreakdown() {
      const map = {};
      (this.details || []).forEach(detail => {
        const qty = Math.max(Number(detail && detail.quantity) || 0, 0);
        const list = Array.isArray(detail && detail.on_invoice_discounts) ? detail.on_invoice_discounts : [];
        if (list.length > 0) {
          list.forEach(item => {
            const perUnit = Math.max(Number(item && item.amount) || 0, 0);
            const total = perUnit * qty;
            if (total <= 0) return;
            const key = String(item.name || "On-Invoice Discount");
            if (!map[key]) map[key] = { name: key, amount: 0 };
            map[key].amount += total;
          });
        } else if ((Number(detail && detail.DiscountNet) || 0) * qty > 0) {
          const key = "Trade Discount";
          if (!map[key]) map[key] = { name: key, amount: 0 };
          map[key].amount += (Number(detail.DiscountNet) || 0) * qty;
        }
      });
      return Object.values(map);
    },
    furtherDiscountBreakdown() {
      const map = {};
      (this.details || []).forEach(detail => {
        const list = Array.isArray(detail && detail.further_discounts) ? detail.further_discounts : [];
        list.forEach(item => {
          const amt = Math.max(Number(item && item.amount) || 0, 0);
          if (amt <= 0) return;
          const parts = [];
          const hasCondVal = item.condition_value !== null && item.condition_value !== undefined && item.condition_value !== "" && Number(item.condition_value) > 0;
          if (item.condition_type === "days") {
            const dueDays = Number(item.due_days || this.purchase.payment_due_days || 0);
            if (hasCondVal) {
              parts.push(`Early ${item.condition_value}d (Due ${dueDays}d)`);
            } else if (dueDays > 0) {
              parts.push(`Due ${dueDays}d`);
            }
          } else {
            if (hasCondVal) parts.push(`${item.condition_value} Qty`);
            if (item.date_from && item.date_to) {
              parts.push(`${item.date_from} to ${item.date_to}`);
            } else if (item.date_from) {
              parts.push(`From ${item.date_from}`);
            } else if (item.date_to) {
              parts.push(`Until ${item.date_to}`);
            }
          }
          const condLabel = parts.join(" · ");
          const key = `${item.name || "Further Discount"}|${condLabel}`;
          if (!map[key]) {
            map[key] = {
              name: String(item.name || "Further Discount"),
              conditionLabel: condLabel,
              amount: 0
            };
          }
          map[key].amount += amt;
        });
      });
      return Object.values(map);
    },
    totalFurtherDiscount() {
      const fromPurchase = Number(this.purchase && this.purchase.further_discount_total);
      if (Number.isFinite(fromPurchase) && fromPurchase > 0) return fromPurchase;
      return (this.details || []).reduce((sum, d) => sum + Math.max(Number(d && d.further_discount_total) || 0, 0), 0);
    },
  },
  metaInfo: {
    title: "Detail Purchase"
  },

  data() {
    return {
      isLoading: true,
      purchase: {},
      details: [],
      tax_summary: [],
      variants: [],
      company: {},
      email: {
        to: "",
        subject: "",
        message: "",
        supplier_name: "",
        Purchase_Ref: ""
      },
      // Optional price format key for frontend display (loaded from system settings/localStorage)
      price_format_key: null
    };
  },

  methods: {
    discountTypeLabel(detail) {
      const method = String((detail && detail.discount_method) || "").toLowerCase();
      if (method === "1" || method === "percentage") {
        return `Percentage (${this.formatNumber(detail.discount, 2)}%)`;
      }
      return "Fixed";
    },

    activeThemeColor() {
      return this.getPrimaryColor || "#663399";
    },

    invoicePricePerItem(detail) {
      const quantity = Number(detail && detail.quantity);
      const total = Number(detail && detail.total);
      return quantity > 0 && Number.isFinite(total) ? total / quantity : 0;
    },

    //----------------------------------- print Purchase -------------------------\\
    Print_Purchase_PDF() {
      // Start the progress bar.
      NProgress.start();
      NProgress.set(0.1);
      let id = this.$route.params.id;
      axios
        .get(`purchase_pdf/${id}`, {
          params: { theme_color: this.activeThemeColor() },
          responseType: "blob", // important
          headers: {
            "Content-Type": "application/json"
          }
        })
     
        .then(response => {
          const url = window.URL.createObjectURL(new Blob([response.data]));
          const link = document.createElement("a");
          link.href = url;
          link.setAttribute(
            "download",
            "purchase_" + this.purchase.Ref + ".pdf"
          );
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

    //------------------------------ Print -------------------------\\
    print() {
      // Fetch HTML from purchase_pdf.blade.php template and print it
      NProgress.start();
      NProgress.set(0.1);
      let id = this.$route.params.id;
      let printWindow = null;
      let printTriggered = false;
      let closeTimeout = null;
      
      axios
        .get(`purchase_print_html/${id}`, {
          params: { theme_color: this.activeThemeColor() }
        })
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

    //------------------------------ Batch expiry helpers -------------------------\\
    isExpired(expiry) {
      if (!expiry) return false;
      const d = new Date(expiry);
      if (isNaN(d.getTime())) return false;
      const today = new Date();
      today.setHours(0, 0, 0, 0);
      d.setHours(0, 0, 0, 0);
      return d.getTime() < today.getTime();
    },

    isNearExpiry(expiry) {
      if (!expiry) return false;
      const d = new Date(expiry);
      if (isNaN(d.getTime())) return false;
      const today = new Date();
      today.setHours(0, 0, 0, 0);
      d.setHours(0, 0, 0, 0);
      const diff = (d.getTime() - today.getTime()) / (1000 * 60 * 60 * 24);
      return diff >= 0 && diff <= 30;
    },

    //------------------------------ Get Status Badge Class -------------------------\\
    getStatusBadgeClass(status) {
      const statusLower = (status || '').toLowerCase();
      const statusClasses = {
        'received': 'invoice-status-badge invoice-status-completed',
        'completed': 'invoice-status-badge invoice-status-completed',
        'pending': 'invoice-status-badge invoice-status-pending',
        'ordered': 'invoice-status-badge invoice-status-partial',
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

    //----------------------------------- Get Details Purchase ------------------------------\\
    Get_Details() {
      let id = this.$route.params.id;
      axios
        .get(`purchases/${id}`)
        .then(response => {
          this.purchase = response.data.purchase;
          this.details = response.data.details;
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

    //---------------------------------------------------- Purchase Email -------------------------------\\
    // purchase_Email(purchase) {
    //   this.email.to = this.purchase.supplier_email;
    //   this.email.Purchase_Ref = this.purchase.Ref;
    //   this.email.supplier_name = this.purchase.supplier_name;
    //   this.Send_Email();
    // },

    //--------------------------------------------- Send Purchase to Email -------------------------------\\
    Send_Email() {
      // Start the progress bar.
      NProgress.start();
      NProgress.set(0.1);
      let id = this.$route.params.id;
      axios
        .post("purchase_send_email", {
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
     
     Purchase_SMS() {
      // Start the progress bar.
      NProgress.start();
      NProgress.set(0.1);
      let id = this.$route.params.id;
      axios
        .post("purchase_send_sms", {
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

    //------ Toast
    makeToast(variant, msg, title) {
      this.$root.$bvToast.toast(msg, {
        title: title,
        variant: variant,
        solid: true
      });
    },


    //------- Remove Purchase

    Delete_Purchase() {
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
            .delete("purchases/" + id)
            .then(() => {
              this.$swal(
                this.$t("Delete_Deleted"),
                this.$t("Deleted_in_successfully"),
                "success"
              );
              this.$router.push({ name: "index_purchases" });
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

  created: function() {
    this.Get_Details();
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
    background: var(--primary-color, #663399);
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
    color: var(--primary-color, #663399);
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
  color: var(--primary-color, #663399);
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
  background: var(--primary-color, #663399);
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
  background: var(--primary-color, #663399);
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
  background: var(--primary-color, #663399);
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

.invoice-product-discount-type {
  margin-top: 1px;
  font-size: 6.5pt;
  font-weight: 600;
  color: #6b7280;
  white-space: nowrap;
}

.invoice-product-tax-rate {
  margin-top: 1px;
  font-size: 6.5pt;
  font-weight: 600;
  color: #6b7280;
  white-space: nowrap;
}

.invoice-product-total-cell {
  padding: 5px;
  text-align: right;
  font-size: 9pt;
  font-weight: bold;
  color: var(--primary-color, #663399);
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
  background: var(--primary-color, #663399);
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
  border-left: 3px solid var(--primary-color, #663399);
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
  color: var(--primary-color, #663399);
  margin: 0;
  letter-spacing: 0.3px;
}
</style>

<!-- Non-scoped styles for htmlToPaper - these will be copied to print window -->
<style>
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
