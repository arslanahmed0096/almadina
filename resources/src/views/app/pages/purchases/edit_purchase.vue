<template>
  <div class="main-content">
    <breadcumb :page="$t('EditPurchase')" :folder="$t('ListPurchases')"/>
    <div v-if="isLoading" class="loading_page spinner spinner-primary mr-3"></div>

    <validation-observer ref="edit_purchase" v-if="!isLoading">
      <b-form @submit.prevent="Submit_Purchase">
        <b-row>
          <b-col lg="12" md="12" sm="12">
            <b-card>
              <b-row>

                <b-modal hide-footer id="open_scan" size="md" title="Barcode Scanner">
                  <qrcode-scanner
                    :qrbox="250" 
                    :fps="10" 
                    style="width: 100%; height: calc(100vh - 56px);"
                    @result="onScan"
                  />
                </b-modal>


                  <!-- date  -->
                <b-col lg="4" md="4" sm="12" class="mb-3">
                  <validation-provider
                    name="date"
                    :rules="{ required: true}"
                    v-slot="validationContext"
                  >
                    <b-form-group :label="$t('date') + ' ' + '*'">
                      <b-form-input
                        :state="getValidationState(validationContext)"
                        aria-describedby="date-feedback"
                        type="date"
                        v-model="purchase.date"
                      ></b-form-input>
                      <b-form-invalid-feedback
                        id="OrderTax-feedback"
                      >{{ validationContext.errors[0] }}</b-form-invalid-feedback>
                    </b-form-group>
             </validation-provider>
             </b-col>
              <!-- warehouse -->
              <b-col lg="4" md="4" sm="12" class="mb-3">
                <validation-provider name="warehouse" :rules="{ required: true}">
                  <b-form-group slot-scope="{ valid, errors }" :label="$t('warehouse') + ' ' + '*'">
                    <v-select
                      :class="{'is-invalid': !!errors.length}"
                      :state="errors[0] ? false : (valid ? true : null)"
                      :disabled="details.length > 0"
                      @input="Selected_Warehouse"
                      v-model="purchase.warehouse_id"
                      :reduce="label => label.value"
                      :placeholder="$t('Choose_Warehouse')"
                      :options="warehouses.map(warehouses => ({label: warehouses.name, value: warehouses.id}))"
                    />
                    <b-form-invalid-feedback>{{ errors[0] }}</b-form-invalid-feedback>
                  </b-form-group>
                </validation-provider>
              </b-col>
             <!-- Supplier -->
                <b-col lg="4" md="4" sm="12" class="mb-3">
                  <validation-provider name="Supplier" :rules="{ required: true}">
                    <b-form-group slot-scope="{ valid, errors }" :label="$t('Supplier') + ' ' + '*'">
                      <v-select
                        :class="{'is-invalid': !!errors.length}"
                        :state="errors[0] ? false : (valid ? true : null)"
                        :disabled="linked_gate_passes.length > 0"
                        v-model="purchase.supplier_id"
                        @input="onSupplierChanged"
                        :reduce="label => label.value"
                        :placeholder="$t('Choose_Supplier')"
                        :options="suppliers.map(suppliers => ({label: suppliers.name, value: suppliers.id}))"
                      />
                      <b-form-invalid-feedback>{{ errors[0] }}</b-form-invalid-feedback>
                    </b-form-group>
                  </validation-provider>
                </b-col>

                <b-col lg="4" md="4" sm="12" class="mb-3">
                  <b-form-group :label="selectedSupplier && selectedSupplier.credit_terms_mode === 'category' ? 'Fallback Credit Days' : 'Allowed Credit Days *'">
                    <b-form-select v-model.number="purchase.payment_due_days" :options="paymentDueDayOptions" :disabled="selectedSupplier && selectedSupplier.credit_terms_mode === 'category'" />
                    <small class="text-muted">{{ selectedSupplierTermsText }} Invoice due date: {{ paymentDueDatePreview }}</small>
                  </b-form-group>
                </b-col>

                <b-col lg="6" md="6" sm="12" class="mb-3">
                  <b-form-group label="Sales Tax Invoice No.">
                    <b-form-input
                      v-model.trim="purchase.sales_tax_invoice_no"
                      maxlength="100"
                      placeholder="Enter sales tax invoice number"
                    />
                  </b-form-group>
                </b-col>

                <b-col lg="6" md="6" sm="12" class="mb-3">
                  <b-form-group label="Delivery Note No.">
                    <b-form-input
                      v-model.trim="purchase.delivery_note_no"
                      maxlength="100"
                      placeholder="Enter delivery note number"
                    />
                  </b-form-group>
                </b-col>

                <b-col v-if="linked_gate_passes.length" lg="12" md="12" sm="12" class="mb-3">
                  <b-form-group label="Gate Pass">
                    <div class="d-flex flex-wrap">
                      <span v-for="gatePass in linked_gate_passes" :key="gatePass.id" class="badge badge-light-primary mr-2 mb-2 p-2">
                        {{ gatePass.number }}<span v-if="gatePass.supplier_gate_pass_number"> ({{ gatePass.supplier_gate_pass_number }})</span>
                      </span>
                    </div>
                  </b-form-group>
                </b-col>

                <!-- Product -->
                <b-col md="12" class="mb-5">
                  <h6>{{$t('ProductName')}}</h6>
                 
                  <div id="autocomplete" class="autocomplete">
                    <div class="input-with-icon">
                      <img src="/assets_setup/scan.png" alt="Scan" class="scan-icon" @click="showModal">
                    <input 
                     :placeholder="$t('Scan_Search_Product_by_Code_Name')"
                      :disabled="linked_gate_passes.length > 0"
                      @input='e => search_input = e.target.value' 
                      @keyup="search(search_input)"
                      @focus="handleFocus"
                      @blur="handleBlur"
                      ref="product_autocomplete"
                      class="autocomplete-input" />
                    </div>
                    <ul class="autocomplete-result-list" v-show="focused">
                      <li class="autocomplete-result" v-for="product_fil in product_filter" @mousedown="SearchProduct(product_fil)">{{getResultValue(product_fil)}}</li>
                    </ul>
                </div>
                </b-col>

                <!-- Order products  -->
                <b-col md="12">
                  <h5>{{$t('order_products')}} *</h5>
                  <div class="table-responsive">
                    <table class="table table-hover purchase-products-table">
                      <thead class="bg-gray-300">
                        <tr>
                          <th scope="col">{{$t('ProductName')}}</th>
                          <th scope="col" class="purchase-quantity-column">{{$t('Qty')}}</th>
                          <th scope="col">RP Price / Unit</th>
                          <th scope="col">Total RP Price</th>
                          <th scope="col">Trade Discount</th>
                          <th scope="col">Net Value Without Tax</th>
                          <th scope="col">GST Tax ({{formatNumber(purchase.tax_rate, 2)}}%)</th>
                          <th scope="col">Total Value With Tax</th>
                          <th scope="col">MRP Without Tax</th>
                          <th scope="col">MRP With Tax</th>
                          <th scope="col">I.Tax Withholding Amount</th>
                          <th scope="col">Invoice Price / Unit</th>
                          <th scope="col">Grand Total</th>
                          <th scope="col">Further Discount</th>
                          <th scope="col">After Further Discount</th>
                          <th scope="col" class="text-center">
                            <i class="fa fa-trash"></i>
                          </th>
                        </tr>
                      </thead>
                      <tbody>
                        <tr v-if="details.length <=0">
                          <td colspan="16">{{$t('NodataAvailable')}}</td>
                        </tr>
                        <template v-for="detail in details">
                        <tr
                          :key="'detail-'+detail.detail_id"
                          :ref="'purchase_detail_' + detail.detail_id"
                          :class="{
                            'row_deleted': detail.del === 1 || detail.no_unit === 0,
                            'purchase-row-highlight': highlightedDetailId === detail.detail_id
                          }"
                        >
                          <td>
                            <strong>{{detail.name}}</strong>
                            <br>
                            <span class="badge badge-success">{{detail.code}}</span>
                            <div v-if="detail.warehouse_location" class="text-muted mt-1" style="font-size: 12px;">
                              {{ $t('Warehouse_Locations') }}: <strong>{{ detail.warehouse_location }}</strong>
                            </div>
                            <div v-if="detail.is_batch_tracked" class="text-info mt-1" style="font-size: 12px;">
                              <i class="fa fa-flask"></i> {{ $t('Track_Batches_Expiry') }}
                            </div>
                            <div v-if="detail.gate_pass_number" class="text-primary mt-1" style="font-size: 12px;">
                              Gate Pass: <strong>{{detail.gate_pass_number}}</strong>
                            </div>
                          </td>
                          <td class="purchase-quantity-column">
                            <div class="purchase-quantity-control">
                              <button type="button" class="btn btn-primary purchase-quantity-button" :disabled="detail.is_gate_pass_item" @click="decrement(detail, detail.detail_id)">−</button>
                              <input
                                type="number"
                                class="form-control purchase-quantity-input"
                                @input="Verified_Qty(detail, detail.detail_id)"
                                @blur="Finalize_Qty(detail, detail.detail_id)"
                                @focus="$event.target.select()"
                                :min="1"
                                v-model.number="detail.quantity"
                                :disabled="detail.del === 1 || detail.no_unit === 0 || detail.is_gate_pass_item"
                              >
                              <button type="button" class="btn btn-primary purchase-quantity-button" :disabled="detail.is_gate_pass_item" @click="increment(detail, detail.detail_id)">+</button>
                            </div>
                          </td>
                          <td>{{currentUser.currency}} {{formatNumber(detail.company_rb_price, 2)}}</td>
                          <td>{{currentUser.currency}} {{formatNumber(detail.company_rb_price * detail.quantity, 2)}}</td>
                          <td>{{currentUser.currency}} {{formatNumber(detail.DiscountNet * detail.quantity, 2)}}</td>
                          <td>{{currentUser.currency}} {{formatNumber(detail.Net_cost * detail.quantity, 2)}}</td>
                          <td>{{currentUser.currency}} {{formatNumber(detail.taxe * detail.quantity, 2)}}</td>
                          <td>{{currentUser.currency}} {{detail.subtotal.toFixed(2)}}</td>
                          <td>{{currentUser.currency}} {{formatNumber(detail.mrp_price * detail.quantity, 2)}}</td>
                          <td>{{currentUser.currency}} {{formatNumber(pricingPreview(detail).mrpWithTax * detail.quantity, 2)}}</td>
                          <td>{{currentUser.currency}} {{formatNumber(detail.withholding_tax * detail.quantity, 2)}}</td>
                          <td>{{currentUser.currency}} {{formatNumber(invoicePricePerUnit(detail), 2)}}</td>
                          <td class="font-weight-bold">
                            {{currentUser.currency}} {{formatNumber(lineGrossGrandTotal(detail), 2)}}
                          </td>
                          <td :class="(Number(detail.further_discount_total) || 0) > 0 ? 'font-weight-bold text-primary' : 'text-muted'">
                            {{currentUser.currency}} {{formatNumber(detail.further_discount_total || 0, 2)}}
                          </td>
                          <td :class="(Number(detail.further_discount_total) || 0) > 0 ? 'font-weight-bold text-success' : 'text-muted'">
                            <template v-if="(Number(detail.further_discount_total) || 0) > 0">
                              {{currentUser.currency}} {{formatNumber(lineGrandTotal(detail), 2)}}
                            </template>
                            <template v-else>—</template>
                          </td>
                          <td v-show="detail.no_unit !== 0" class="text-center">
                            <div class="d-inline-flex align-items-center justify-content-center" style="gap: 6px;">
                              <lucide-icon class="text-25 text-success cursor-pointer" name="pencil" title="Edit Item" v-if="currentUserPermissions && currentUserPermissions.includes('edit_product_purchase')" @click="Modal_Updat_Detail(detail)" />
                              <button
                                type="button"
                                class="btn btn-sm px-2 py-1"
                                :class="(Number(detail.further_discount_total) || 0) > 0 ? 'btn-primary' : 'btn-outline-primary'"
                                title="Apply Further Discount on Grand Total"
                                @click="Modal_Further_Discount(detail)"
                              >
                                <lucide-icon name="percent" :size="14" />
                              </button>
                              <lucide-icon v-if="!detail.is_gate_pass_item" class="text-25 text-danger cursor-pointer" name="x" @click="delete_Product_Detail(detail.detail_id)" />
                            </div>
                          </td>
                        </tr>
                        <tr v-if="detail.is_batch_tracked && detail.no_unit !== 0 && detail.del !== 1"
                            :key="'batches-'+detail.detail_id" :style="{ background: 'transparent' }">
                          <td colspan="16" :style="{ padding: '0 8px 16px 8px', border: 'none' }">
                            <div
                              :style="{
                                background: 'linear-gradient(135deg, #f0f9ff 0%, #eef2ff 100%)',
                                border: '1px solid #e0e7ff',
                                borderLeft: '4px solid #6366f1',
                                borderRadius: '10px',
                                padding: '14px 18px',
                                boxShadow: '0 1px 3px rgba(15,23,42,0.04)'
                              }"
                            >
                              <!-- Header -->
                              <div
                                :style="{
                                  display: 'flex',
                                  justifyContent: 'space-between',
                                  alignItems: 'center',
                                  marginBottom: '12px',
                                  flexWrap: 'wrap',
                                  gap: '8px'
                                }"
                              >
                                <div :style="{ display: 'flex', alignItems: 'center', gap: '10px', flexWrap: 'wrap' }">
                                  <div
                                    :style="{
                                      width: '32px', height: '32px',
                                      borderRadius: '8px',
                                      background: '#6366f1',
                                      color: '#fff',
                                      display: 'flex',
                                      alignItems: 'center',
                                      justifyContent: 'center',
                                      boxShadow: '0 2px 6px rgba(99,102,241,0.35)'
                                    }"
                                  >
                                    <lucide-icon name="receipt-text" :style="{ fontSize: '16px' }" />
                                  </div>
                                  <div>
                                    <div :style="{ fontSize: '14px', fontWeight: '700', color: '#1e293b', lineHeight: '1.1' }">
                                      {{ $t('Batches') }}
                                    </div>
                                    <div :style="{ fontSize: '11px', color: '#64748b', marginTop: '2px' }">
                                      {{ (detail.batches || []).length }} {{ $t('items') || 'items' }}
                                      <span v-if="(detail.batches || []).length" :style="{ marginLeft: '6px' }">
                                        · {{ $t('Total') }}: <strong :style="{ color: '#0f172a' }">{{ formatNumber(batchTotalQty(detail), 2) }}</strong>
                                        / {{ formatNumber(detail.quantity || 0, 2) }}
                                      </span>
                                    </div>
                                  </div>
                                </div>
                                <button
                                  type="button"
                                  @click="add_batch(detail)"
                                  :style="{
                                    background: '#6366f1',
                                    color: '#fff',
                                    border: 'none',
                                    padding: '7px 14px',
                                    borderRadius: '8px',
                                    fontSize: '12px',
                                    fontWeight: '600',
                                    cursor: 'pointer',
                                    display: 'inline-flex',
                                    alignItems: 'center',
                                    gap: '6px',
                                    boxShadow: '0 2px 6px rgba(99,102,241,0.25)',
                                    transition: 'all 0.2s'
                                  }"
                                  onmouseover="this.style.background='#4f46e5'; this.style.transform='translateY(-1px)'"
                                  onmouseout="this.style.background='#6366f1'; this.style.transform='translateY(0)'"
                                >
                                  <lucide-icon name="plus" /> {{ $t('Add') }}
                                </button>
                              </div>

                              <!-- Batches table -->
                              <div v-if="(detail.batches || []).length" :style="{ background: '#ffffff', borderRadius: '8px', overflow: 'hidden', border: '1px solid #e2e8f0' }">
                                <table :style="{ width: '100%', marginBottom: '0', borderCollapse: 'separate', borderSpacing: '0', fontSize: '12px' }">
                                  <thead>
                                    <tr>
                                      <th :style="batchThStyle">{{ $t('Batch_No') }}</th>
                                      <th :style="batchThStyle">{{ $t('Expiry_Date') }}</th>
                                      <th :style="batchThStyle">{{ $t('Mfg_Date') }}</th>
                                      <th :style="{ ...batchThStyle, textAlign: 'right' }">{{ $t('quantity') }}</th>
                                      <th :style="{ ...batchThStyle, textAlign: 'right' }">{{ $t('cost') }}</th>
                                      <th :style="{ ...batchThStyle, width: '40px', textAlign: 'center' }"></th>
                                    </tr>
                                  </thead>
                                  <tbody>
                                    <tr v-for="(b, bIdx) in detail.batches" :key="'b-'+detail.detail_id+'-'+bIdx" :style="{ background: bIdx % 2 === 0 ? '#ffffff' : '#fafbff' }">
                                      <td :style="batchTdStyle">
                                        <b-form-input size="sm" v-model="b.batch_no" :placeholder="$t('Batch_No')" :style="batchInputStyle" />
                                      </td>
                                      <td :style="batchTdStyle">
                                        <b-form-input size="sm" type="date" v-model="b.expiry_date" :style="batchInputStyle" />
                                      </td>
                                      <td :style="batchTdStyle">
                                        <b-form-input size="sm" type="date" v-model="b.mfg_date" :style="batchInputStyle" />
                                      </td>
                                      <td :style="batchTdStyle">
                                        <b-form-input
                                          size="sm"
                                          type="text"
                                          inputmode="decimal"
                                          lang="en"
                                          pattern="[0-9]*[.,]?[0-9]*"
                                          :value="b.qty"
                                          @input="val => onBatchNumberInput(b, 'qty', val)"
                                          :style="{ ...batchInputStyle, textAlign: 'right', fontWeight: '600' }"
                                        />
                                      </td>
                                      <td :style="batchTdStyle">
                                        <b-form-input
                                          size="sm"
                                          type="text"
                                          inputmode="decimal"
                                          lang="en"
                                          pattern="[0-9]*[.,]?[0-9]*"
                                          :value="b.unit_cost"
                                          @input="val => onBatchNumberInput(b, 'unit_cost', val)"
                                          :style="{ ...batchInputStyle, textAlign: 'right' }"
                                        />
                                      </td>
                                      <td :style="{ ...batchTdStyle, textAlign: 'center' }">
                                        <button
                                          type="button"
                                          @click="remove_batch(detail, bIdx)"
                                          :style="{
                                            width: '28px', height: '28px',
                                            borderRadius: '6px',
                                            border: '1px solid #fecaca',
                                            background: '#fef2f2',
                                            color: '#dc2626',
                                            cursor: 'pointer',
                                            display: 'inline-flex',
                                            alignItems: 'center',
                                            justifyContent: 'center',
                                            transition: 'all 0.2s'
                                          }"
                                          onmouseover="this.style.background='#dc2626'; this.style.color='#fff'; this.style.borderColor='#dc2626'"
                                          onmouseout="this.style.background='#fef2f2'; this.style.color='#dc2626'; this.style.borderColor='#fecaca'"
                                        >
                                          <lucide-icon name="x" />
                                        </button>
                                      </td>
                                    </tr>
                                  </tbody>
                                </table>
                              </div>

                              <!-- Empty state -->
                              <div
                                v-else
                                :style="{
                                  background: '#ffffff',
                                  border: '1px dashed #cbd5e1',
                                  borderRadius: '8px',
                                  padding: '24px 16px',
                                  textAlign: 'center',
                                  color: '#64748b'
                                }"
                              >
                                <div :style="{ fontSize: '24px', marginBottom: '6px', opacity: '0.5' }">
                                  <lucide-icon name="inbox" />
                                </div>
                                <div :style="{ fontSize: '13px', fontWeight: '500' }">
                                  {{ $t('NodataAvailable') }}
                                </div>
                                <div :style="{ fontSize: '11px', marginTop: '4px', opacity: '0.8' }">
                                  {{ $t('Click_Add_To_Start') || 'Click "Add" to create a batch' }}
                                </div>
                              </div>

                              <!-- Mismatch warning -->
                              <div
                                v-if="batchQtyMismatch(detail)"
                                :style="{
                                  marginTop: '10px',
                                  background: '#fef2f2',
                                  border: '1px solid #fecaca',
                                  borderLeft: '3px solid #dc2626',
                                  color: '#991b1b',
                                  padding: '8px 12px',
                                  borderRadius: '6px',
                                  fontSize: '12px',
                                  display: 'flex',
                                  alignItems: 'center',
                                  gap: '8px'
                                }"
                              >
                                <lucide-icon name="alert-triangle" :style="{ color: '#dc2626', fontSize: '14px' }" />
                                <span>{{ $t('Batch_Qty_Mismatch') }}</span>
                              </div>
                            </div>
                          </td>
                        </tr>
                        </template>
                        <tr v-if="details.length" class="font-weight-bold" style="background: transparent;">
                          <td class="text-left" style="white-space: nowrap;">Total Quantity</td>
                          <td class="purchase-quantity-column text-center">{{ formatNumber(totalQuantity, 2) }}</td>
                          <td colspan="14"></td>
                        </tr>
                      </tbody>
                    </table>
                  </div>
                </b-col>

                <b-col md="12" class="mt-4 mb-3">
                  <b-row>
                    <!-- Section 1: Purchase Summary -->
                    <b-col lg="4" md="4" sm="12" class="mb-3 mb-md-0">
                      <div class="p-3 rounded border h-100" style="border-color: #e2e8f0 !important; background: #ffffff;">
                        <h6 class="font-weight-bold mb-3 pb-2 border-bottom" style="color: #1e293b;">
                          Purchase Summary
                        </h6>
                        <table class="table table-striped table-sm mb-0">
                          <tbody>
                            <tr>
                              <td class="bold">Total RP Price</td>
                              <td class="text-right">{{currentUser.currency}} {{formatNumber(purchaseSummary.totalRpPrice, 2)}}</td>
                            </tr>
                            <tr>
                              <td class="bold">Total Trade Discount</td>
                              <td class="text-right">-{{currentUser.currency}} {{formatNumber(purchaseSummary.totalTradeDiscount, 2)}}</td>
                            </tr>
                            <tr>
                              <td class="bold">Net Value Without Tax</td>
                              <td class="text-right">{{currentUser.currency}} {{formatNumber(purchaseSummary.netValueWithoutTax, 2)}}</td>
                            </tr>
                            <tr>
                              <td class="bold">Total GST Tax</td>
                              <td class="text-right">+{{currentUser.currency}} {{formatNumber(purchaseSummary.totalGst, 2)}} ({{formatNumber(purchase.tax_rate, 2)}}%)</td>
                            </tr>
                            <tr>
                              <td class="bold">Total Value With Tax</td>
                              <td class="text-right">{{currentUser.currency}} {{formatNumber(purchaseSummary.totalValueWithTax, 2)}}</td>
                            </tr>
                            <tr>
                              <td class="bold">Total WHT Tax</td>
                              <td class="text-right">+{{currentUser.currency}} {{formatNumber(purchaseSummary.totalWht, 2)}} ({{formatNumber(withholding_tax_rate, 2)}}%)</td>
                            </tr>
                            <tr>
                              <td class="bold">Invoice Total</td>
                              <td class="text-right">{{currentUser.currency}} {{formatNumber(purchaseSummary.invoiceTotal, 2)}}</td>
                            </tr>
                            <tr>
                              <td class="bold">Order Discount</td>
                              <td class="text-right">-{{currentUser.currency}} {{formatNumber(purchase.discount, 2)}}</td>
                            </tr>
                            <tr>
                              <td class="bold">{{$t('Shipping')}}</td>
                              <td class="text-right">{{currentUser.currency}} {{purchase.shipping.toFixed(2)}}</td>
                            </tr>
                            <tr>
                              <td><span class="font-weight-bold">Grand Total</span></td>
                              <td class="text-right"><span class="font-weight-bold">{{currentUser.currency}} {{GrandTotal.toFixed(2)}}</span></td>
                            </tr>
                          </tbody>
                        </table>
                      </div>
                    </b-col>

                    <!-- Section 2: On-Invoice Discounts -->
                    <b-col lg="4" md="4" sm="12" class="mb-3 mb-md-0">
                      <div class="p-3 rounded border h-100 d-flex flex-column" style="border-color: #e2e8f0 !important; background: #ffffff;">
                        <h6 class="font-weight-bold mb-3 pb-2 border-bottom" style="color: #1e293b;">
                          On-Invoice Discounts
                        </h6>
                        <div class="flex-grow-1">
                          <div v-if="!onInvoiceDiscountBreakdown.length" class="text-muted small py-3 text-center">
                            No on-invoice discounts applied.
                          </div>
                          <table v-else class="table table-striped table-sm mb-0">
                            <tbody>
                              <tr v-for="(item, idx) in onInvoiceDiscountBreakdown" :key="'oi-sum-' + idx">
                                <td class="bold">{{ item.name }}</td>
                                <td class="text-right font-weight-bold">{{currentUser.currency}} {{formatNumber(item.amount, 2)}}</td>
                              </tr>
                            </tbody>
                          </table>
                        </div>
                        <table class="table table-sm mb-0 mt-2 border-top">
                          <tbody>
                            <tr>
                              <td class="font-weight-bold" style="color: #1e293b;">Total On-Invoice Discount</td>
                              <td class="text-right font-weight-bold text-primary">
                                {{currentUser.currency}} {{formatNumber(purchaseSummary.totalTradeDiscount, 2)}}
                              </td>
                            </tr>
                          </tbody>
                        </table>
                      </div>
                    </b-col>

                    <!-- Section 3: Further Discounts (Receivable) -->
                    <b-col lg="4" md="4" sm="12">
                      <div class="p-3 rounded border h-100 d-flex flex-column" style="border-color: #e2e8f0 !important; background: #ffffff;">
                        <h6 class="font-weight-bold mb-3 pb-2 border-bottom" style="color: #1e293b;">
                          Further Discounts (Receivable)
                        </h6>
                        <div class="flex-grow-1">
                          <div v-if="!furtherDiscountBreakdown.length" class="text-muted small py-3 text-center">
                            No further discounts applied.
                          </div>
                          <table v-else class="table table-striped table-sm mb-0">
                            <tbody>
                              <tr v-for="(item, idx) in furtherDiscountBreakdown" :key="'fd-sum-' + idx">
                                <td>
                                  <span class="bold">{{ item.name }}</span>
                                  <small v-if="item.conditionLabel" class="d-block text-muted">{{ item.conditionLabel }}</small>
                                </td>
                                <td class="text-right font-weight-bold text-primary align-middle">
                                  {{currentUser.currency}} {{formatNumber(item.amount, 2)}}
                                </td>
                              </tr>
                            </tbody>
                          </table>
                        </div>
                        <table class="table table-sm mb-0 mt-2 border-top">
                          <tbody>
                            <tr>
                              <td class="font-weight-bold text-primary">Total Further Discount</td>
                              <td class="text-right font-weight-bold text-primary">
                                {{currentUser.currency}} {{formatNumber(purchaseSummary.totalFurtherDiscount, 2)}}
                              </td>
                            </tr>
                            <tr>
                              <td class="font-weight-bold text-success">After Further Discount</td>
                              <td class="text-right font-weight-bold" :class="purchaseSummary.totalFurtherDiscount > 0 ? 'text-success' : 'text-muted'">
                                <template v-if="purchaseSummary.totalFurtherDiscount > 0">
                                  {{currentUser.currency}} {{formatNumber(Math.max(0, GrandTotal - purchaseSummary.totalFurtherDiscount), 2)}}
                                </template>
                                <template v-else>—</template>
                              </td>
                            </tr>
                          </tbody>
                        </table>
                      </div>
                    </b-col>
                  </b-row>
                </b-col>

                <b-col md="12">
                  <b-form-group :label="$t('Note')">
                    <textarea
                      v-model="purchase.notes"
                      rows="4"
                      class="form-control"
                      :placeholder="$t('Afewwords')"
                    ></textarea>
                  </b-form-group>
                </b-col>
                <b-col md="12">
                  <b-form-group>
                    <b-button
                      variant="primary"
                      @click="Submit_Purchase"
                      :disabled="SubmitProcessing || hasBatchValidationErrors"
                      :title="hasBatchValidationErrors ? $t('Batch_Qty_Mismatch') : ''"
                    >
                      <span v-if="SubmitProcessing" class="spinner sm spinner-white mr-2"></span>
                      <lucide-icon v-else class="me-2 font-weight-bold" name="check" />
                      {{ SubmitProcessing ? ($t('Saving') || 'Saving...') : $t('submit') }}
                    </b-button>
                    <div v-if="hasBatchValidationErrors" class="text-danger mt-2" style="font-size: 13px;">
                      <lucide-icon name="alert-triangle" style="vertical-align: middle; margin-right: 4px;" />
                      <template v-if="firstBatchErrorDetail && (!firstBatchErrorDetail.batches || firstBatchErrorDetail.batches.length === 0)">
                        {{ $t('Batch_Required_For_Item') || 'Add at least one batch for' }}: <strong>{{ firstBatchErrorDetail.name }}</strong>
                      </template>
                      <template v-else>
                        {{ $t('Batch_Qty_Mismatch') }}
                      </template>
                    </div>
                     <div v-once class="typo__p" v-if="SubmitProcessing">
                      <div class="spinner sm spinner-primary mt-3"></div>
                    </div>
                  </b-form-group>
                </b-col>
              </b-row>
            </b-card>
          </b-col>
        </b-row>
      </b-form>
    </validation-observer>

    <!-- Show Modal Update Detail Product -->
    <validation-observer ref="Update_Detail_purchase">
      <b-modal hide-footer size="xl" dialog-class="purchase-detail-dialog" id="form_Update_Detail" :title="detail.name">
        <b-form @submit.prevent="submit_Update_Detail">
          <b-row>
            <b-col lg="6" md="6" sm="12">
              <validation-provider name="RP Price" :rules="{ required: true, regex: /^\d*\.?\d*$/}" v-slot="validationContext">
                <b-form-group label="RP Price *">
                  <b-form-input v-model.number="detail.Unit_cost" :state="getValidationState(validationContext)" />
                </b-form-group>
              </validation-provider>
            </b-col>

            <!-- Supplier On-Invoice Discounts -->
            <b-col v-if="detail.on_invoice_discounts && detail.on_invoice_discounts.length" lg="12" md="12" sm="12" class="mb-3">
              <div class="p-3 rounded border" style="background: transparent; border-color: #e2e8f0 !important;">
                <div class="d-flex justify-content-between align-items-center mb-2">
                  <span class="font-weight-bold" style="color: #1e293b;">On-Invoice Discounts (Supplier)</span>
                  <span class="font-weight-bold small" style="color: #334155;">Total: {{ currentUser.currency }} {{ formatNumber(pricingPreview(detail).tradeDiscount, 2) }}</span>
                </div>
                <div class="table-responsive">
                  <table class="table table-sm table-bordered bg-white mb-0">
                    <thead class="thead-light">
                      <tr>
                        <th style="width: 34%;">Discount Name</th>
                        <th style="width: 24%;">Type</th>
                        <th style="width: 26%;">Value</th>
                        <th style="width: 16%;" class="text-right">Amount</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr v-for="(disc, idx) in detail.on_invoice_discounts" :key="'oi-disc-' + disc.purchase_discount_id + '-' + idx">
                        <td class="align-middle font-weight-bold text-dark">{{ disc.name }}</td>
                        <td class="align-middle">
                          <b-form-select
                            v-model="disc.type"
                            size="sm"
                            :options="[
                              { value: 'fixed', text: 'Fixed' },
                              { value: 'percentage', text: 'Percentage' }
                            ]"
                          />
                        </td>
                        <td class="align-middle">
                          <b-input-group size="sm" :prepend="disc.type === 'fixed' ? currentUser.currency : null" :append="disc.type === 'percentage' ? '%' : null">
                            <b-form-input
                              type="number"
                              min="0"
                              :max="disc.type === 'percentage' ? 100 : null"
                              step="0.01"
                              v-model.number="disc.value"
                              placeholder="0"
                            />
                          </b-input-group>
                        </td>
                        <td class="align-middle text-right font-weight-bold">
                          {{ currentUser.currency }} {{ formatNumber(computeOnInvoiceDiscountAmount(disc, detail.Unit_cost), 2) }}
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>
            </b-col>

            <b-col v-if="!detail.on_invoice_discounts || !detail.on_invoice_discounts.length" lg="6" md="6" sm="12">
              <validation-provider name="Discount Method" :rules="{ required: true}">
                <b-form-group slot-scope="{ valid, errors }" label="Discount Type *">
                  <v-select
                    v-model="detail.discount_Method"
                    @input="discountMethodChanged"
                    :reduce="label => label.value"
                    placeholder="Choose discount type"
                    :class="{'is-invalid': !!errors.length}"
                    :state="errors[0] ? false : (valid ? true : null)"
                    :options="[{label: 'Fixed', value: '2'}, {label: 'Percentage', value: '1'}]"
                  />
                </b-form-group>
              </validation-provider>
            </b-col>

            <b-col v-if="(!detail.on_invoice_discounts || !detail.on_invoice_discounts.length) && detail.discount_Method == '1'" lg="6" md="6" sm="12">
              <validation-provider name="Discount Percentage" :rules="{ required: true, min_value: 0, max_value: 100 }" v-slot="validationContext">
                <b-form-group label="Discount Percentage *">
                  <b-input-group append="%" class="discount-percentage-input">
                    <b-form-input type="number" min="0" max="100" step="0.01" v-model.number="detail.discount" :state="getValidationState(validationContext)" />
                  </b-input-group>
                </b-form-group>
              </validation-provider>
            </b-col>

            <b-col lg="6" md="6" sm="12">
              <validation-provider v-if="(!detail.on_invoice_discounts || !detail.on_invoice_discounts.length) && detail.discount_Method == '2'" name="Trade Discount" :rules="{ required: true, min_value: 0 }" v-slot="validationContext">
                <b-form-group label="Trade Discount *">
                  <b-input-group :prepend="currentUser.currency">
                    <b-form-input type="number" min="0" step="0.01" v-model.number="detail.discount" :state="getValidationState(validationContext)" />
                  </b-input-group>
                </b-form-group>
              </validation-provider>
              <b-form-group v-else label="Trade Discount">
                <b-input-group :prepend="currentUser.currency">
                  <b-form-input :value="formatNumber(pricingPreview(detail).tradeDiscount, 2)" readonly />
                </b-input-group>
              </b-form-group>
            </b-col>

            <b-col lg="6" md="6" sm="12">
              <b-form-group label="Net Value Without Tax"><b-input-group :prepend="currentUser.currency"><b-form-input :value="formatNumber(pricingPreview(detail).netValue, 2)" readonly /></b-input-group></b-form-group>
            </b-col>
            <b-col lg="6" md="6" sm="12">
              <b-form-group :label="'GST (' + formatNumber(purchase.tax_rate, 2) + '%)'"><b-input-group :prepend="currentUser.currency"><b-form-input :value="formatNumber(pricingPreview(detail).gstAmount, 2)" readonly /></b-input-group></b-form-group>
            </b-col>
            <b-col lg="6" md="6" sm="12">
              <b-form-group label="Total Value With Tax"><b-input-group :prepend="currentUser.currency"><b-form-input :value="formatNumber(pricingPreview(detail).totalWithTax, 2)" readonly /></b-input-group></b-form-group>
            </b-col>

            <b-col lg="6" md="6" sm="12">
              <validation-provider name="MRP Without Tax" :rules="{ regex: /^\d*\.?\d*$/}" v-slot="validationContext">
                <b-form-group label="MRP Without Tax"><b-form-input v-model.number="detail.mrp_price" :state="getValidationState(validationContext)" /></b-form-group>
              </validation-provider>
            </b-col>
            <b-col lg="6" md="6" sm="12">
              <b-form-group label="MRP With Tax"><b-input-group :prepend="currentUser.currency"><b-form-input :value="formatNumber(pricingPreview(detail).mrpWithTax, 2)" readonly /></b-input-group></b-form-group>
            </b-col>
            <b-col lg="6" md="6" sm="12">
              <b-form-group label="I.Tax Withholding Rate"><b-input-group append="%"><b-form-input :value="formatNumber(withholding_tax_rate, 2)" readonly /></b-input-group></b-form-group>
            </b-col>
            <b-col lg="6" md="6" sm="12">
              <b-form-group label="I.Tax Withholding Amount"><b-input-group :prepend="currentUser.currency"><b-form-input :value="formatNumber(pricingPreview(detail).withholdingAmount, 2)" readonly /></b-input-group></b-form-group>
            </b-col>
            <b-col lg="6" md="6" sm="12">
              <b-form-group label="Net Payable Including Withholding"><b-input-group :prepend="currentUser.currency"><b-form-input :value="formatNumber(pricingPreview(detail).netPayable, 2)" readonly /></b-input-group></b-form-group>
            </b-col>
            <b-col lg="6" md="6" sm="12">
              <b-form-group label="Purchase Unit *"><b-form-input :value="detail.unitPurchase" readonly /></b-form-group>
            </b-col>

            <b-col lg="12" md="12" sm="12" v-show="detail.is_imei">
              <b-form-group :label="$t('Add_product_IMEI_Serial_number')"><b-form-input v-model="detail.imei_number" :placeholder="$t('Add_product_IMEI_Serial_number')" /></b-form-group>
            </b-col>
            <b-col md="12">
              <b-form-group>
                <b-button variant="primary" type="submit" :disabled="Submit_Processing_detail">{{$t('submit')}}</b-button>
              </b-form-group>
            </b-col>
          </b-row>
        </b-form>
      </b-modal>
    </validation-observer>

    <!-- Further Discount Modal (Applied on Line Grand Total) -->
    <b-modal
      id="form_Further_Discount"
      dialog-class="purchase-detail-dialog"
      :title="'Further Discounts — ' + (furtherDetail.name || '')"
      hide-footer
      size="xl"
    >
      <b-row>
        <b-col lg="4" md="4" sm="12">
          <b-form-group label="Grand Total (Payable to Company)">
            <b-input-group :prepend="currentUser.currency">
              <b-form-input :value="formatNumber(furtherDetail.gross_grand_total, 2)" readonly />
            </b-input-group>
          </b-form-group>
        </b-col>
        <b-col lg="4" md="4" sm="12">
          <b-form-group label="Pending Further Discount (Receivable)">
            <b-input-group :prepend="currentUser.currency">
              <b-form-input :value="formatNumber(furtherModalTotalDiscount, 2)" readonly class="font-weight-bold text-primary" />
            </b-input-group>
          </b-form-group>
        </b-col>
        <b-col lg="4" md="4" sm="12">
          <b-form-group label="After Further Discount">
            <b-input-group :prepend="currentUser.currency">
              <b-form-input
                :value="furtherModalTotalDiscount > 0 ? formatNumber(furtherModalNetGrandTotal, 2) : ''"
                placeholder="—"
                readonly
                :class="furtherModalTotalDiscount > 0 ? 'font-weight-bold text-success' : 'text-muted'"
              />
            </b-input-group>
          </b-form-group>
        </b-col>

        <b-col lg="12" md="12" sm="12" class="mb-3">
          <div v-if="!furtherDetail.further_discounts || !furtherDetail.further_discounts.length" class="text-center text-muted py-4 border rounded">
            No Further Discounts are configured for this supplier. Add them under <strong>Edit Supplier → Further Discounts</strong>.
          </div>

          <div v-else class="further-discount-list">
            <div
              v-for="(disc, idx) in furtherDetail.further_discounts"
              :key="'fd-disc-' + disc.purchase_discount_id + '-' + idx"
              class="p-3 mb-2 rounded border"
              :style="{
                background: computeFurtherDiscountAmount(disc, furtherDetail.gross_grand_total) > 0 ? '#fafaff' : '#ffffff',
                borderColor: computeFurtherDiscountAmount(disc, furtherDetail.gross_grand_total) > 0 ? '#c7d2fe' : '#e2e8f0'
              }"
            >
              <!-- Card Header -->
              <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                <div class="d-flex align-items-center flex-wrap" style="gap: 8px;">
                  <span class="font-weight-bold" style="color: #1e293b; font-size: 0.95rem;">{{ disc.name }}</span>
                  <button
                    type="button"
                    class="btn btn-link btn-sm p-0 text-muted"
                    style="font-size: 0.78rem; text-decoration: underline;"
                    @click="toggleFurtherConditionType(disc)"
                  >
                    {{ disc.condition_type === 'days' ? 'Switch to Qty & Dates' : 'Switch to Early Payment Days' }}
                  </button>
                </div>
                <span
                  class="font-weight-bold"
                  :class="computeFurtherDiscountAmount(disc, furtherDetail.gross_grand_total) > 0 ? 'text-primary' : 'text-muted'"
                  style="font-size: 0.95rem;"
                >
                  {{ currentUser.currency }} {{ formatNumber(computeFurtherDiscountAmount(disc, furtherDetail.gross_grand_total), 2) }}
                </span>
              </div>

              <!-- Card Fields -->
              <b-row class="align-items-end">
                <b-col lg="2" md="3" sm="6">
                  <b-form-group label="Type" label-size="sm" class="mb-2 mb-md-0">
                    <b-form-select
                      v-model="disc.type"
                      size="sm"
                      :options="[
                        { value: 'fixed', text: 'Fixed' },
                        { value: 'percentage', text: 'Percentage' }
                      ]"
                    />
                  </b-form-group>
                </b-col>

                <b-col lg="3" md="3" sm="6">
                  <b-form-group label="Discount Value" label-size="sm" class="mb-2 mb-md-0">
                    <b-input-group size="sm" :prepend="disc.type === 'fixed' ? currentUser.currency : null" :append="disc.type === 'percentage' ? '%' : null">
                      <b-form-input
                        type="number"
                        min="0"
                        :max="disc.type === 'percentage' ? 100 : null"
                        step="0.01"
                        v-model.number="disc.value"
                        placeholder="0"
                      />
                    </b-input-group>
                  </b-form-group>
                </b-col>

                <!-- Qty & Date Range Fields -->
                <template v-if="disc.condition_type === 'qty'">
                  <b-col lg="2" md="3" sm="6">
                    <b-form-group label="Target Qty" label-size="sm" class="mb-2 mb-md-0">
                      <b-form-input
                        type="number"
                        min="0"
                        step="1"
                        size="sm"
                        v-model.number="disc.condition_value"
                        placeholder="e.g. 1000"
                      />
                    </b-form-group>
                  </b-col>

                  <b-col lg="5" md="3" sm="6">
                    <b-form-group label="Valid Period (From – To)" label-size="sm" class="mb-0">
                      <div class="d-flex align-items-center further-discount-date-picker" style="gap: 6px;">
                        <date-range-picker
                          v-model="disc.date_range"
                          :locale-data="furtherDateLocale"
                          :ranges="furtherDateRanges"
                          :autoApply="true"
                          :showDropdowns="true"
                          opens="left"
                          drops="down"
                          class="flex-grow-1"
                          @update="onFurtherDateRangeUpdate(disc, $event)"
                        >
                          <template v-slot:input>
                            <button type="button" class="btn btn-sm btn-outline-secondary w-100 d-flex align-items-center justify-content-between further-discount-date-btn">
                              <span class="d-flex align-items-center" style="gap: 6px;">
                                <lucide-icon name="calendar-days" :size="14" />
                                <span v-if="disc.date_from && disc.date_to">{{ disc.date_from }} — {{ disc.date_to }}</span>
                                <span v-else class="text-muted">Select date range</span>
                              </span>
                            </button>
                          </template>
                        </date-range-picker>
                        <b-button
                          v-if="disc.date_from || disc.date_to"
                          size="sm"
                          variant="outline-secondary"
                          type="button"
                          title="Clear dates"
                          @click="clearFurtherDateRange(disc)"
                        >
                          <lucide-icon name="x" :size="13" />
                        </b-button>
                      </div>
                    </b-form-group>
                  </b-col>
                </template>

                <!-- Early Payment Days Fields -->
                <template v-else>
                  <b-col lg="2" md="2" sm="4">
                    <b-form-group label="Invoice Due" label-size="sm" class="mb-2 mb-md-0">
                      <b-form-input
                        size="sm"
                        :value="(Number(purchase.payment_due_days) || 0) + ' days'"
                        readonly
                      />
                    </b-form-group>
                  </b-col>

                  <b-col lg="2" md="2" sm="4">
                    <b-form-group label="Early By (Days)" label-size="sm" class="mb-2 mb-md-0">
                      <b-form-input
                        type="number"
                        min="0"
                        :max="Number(purchase.payment_due_days) || null"
                        step="1"
                        size="sm"
                        v-model.number="disc.condition_value"
                        placeholder="e.g. 5"
                      />
                    </b-form-group>
                  </b-col>

                  <b-col lg="3" md="2" sm="4">
                    <b-form-group label="Pay By Date" label-size="sm" class="mb-0">
                      <b-form-input
                        size="sm"
                        :value="Number(disc.condition_value) > 0
                          ? earlyPaymentTargetDate(disc.condition_value) + ' (' + Math.max(0, (Number(purchase.payment_due_days) || 0) - Number(disc.condition_value)) + 'd)'
                          : paymentDueDatePreview"
                        readonly
                        :class="Number(disc.condition_value) > 0 ? 'font-weight-bold text-primary' : 'text-muted'"
                      />
                    </b-form-group>
                  </b-col>
                </template>
              </b-row>
            </div>
            <small class="text-muted d-block mt-1">
              Note: Further discounts are saved on the purchase ledger as pending supplier receivables without changing the invoice Grand Total.
            </small>
          </div>
        </b-col>

        <b-col md="12">
          <div class="d-flex justify-content-start" style="gap: 8px;">
            <b-button
              variant="primary"
              type="button"
              :disabled="!furtherDetail.further_discounts || !furtherDetail.further_discounts.length"
              @click="Save_Further_Discount"
            >
              {{$t('submit')}}
            </b-button>
            <b-button variant="outline-secondary" type="button" @click="$bvModal.hide('form_Further_Discount')">
              {{$t('Cancel')}}
            </b-button>
          </div>
        </b-col>
      </b-row>
    </b-modal>
  </div>
</template>

<script>
import { mapActions, mapGetters } from "vuex";
import NProgress from "nprogress";
import DateRangePicker from "vue2-daterange-picker";
import "vue2-daterange-picker/dist/vue2-daterange-picker.css";

export default {
  components: {
    "date-range-picker": DateRangePicker
  },
  metaInfo: {
    title: "Edit Purchase"
  },
  data() {
    return {
      focused: false,
      timer:null,
      highlightTimer: null,
      highlightedDetailId: null,
      withholding_tax_rate: 0,
      managed_taxes: [],
      linked_gate_passes: [],
      search_input:'',
      product_filter:[],
      productsLoading: false,
      isLoading: true,
      SubmitProcessing:false,
      Submit_Processing_detail:false,

      // ——— Inline styles for batches section ———
      batchThStyle: {
        padding: '8px 10px',
        background: '#f1f5f9',
        borderBottom: '1px solid #e2e8f0',
        fontSize: '10px',
        fontWeight: '700',
        color: '#475569',
        textTransform: 'uppercase',
        letterSpacing: '0.5px',
        textAlign: 'left'
      },
      batchTdStyle: {
        padding: '6px 10px',
        borderBottom: '1px solid #f1f5f9',
        verticalAlign: 'middle'
      },
      batchInputStyle: {
        height: '30px',
        fontSize: '12px',
        padding: '4px 8px'
      },

      warehouses: [],
      suppliers: [],
      products: [],
      details: [],
      detail: {},
      furtherDetail: {
        detail_id: null,
        name: "",
        gross_grand_total: 0,
        further_discounts: []
      },
      furtherDateLocale: {
        Label: "Apply",
        cancelLabel: "Cancel",
        weekLabel: "W",
        customRangeLabel: "Custom Range",
        daysOfWeek: ["Su", "Mo", "Tu", "We", "Th", "Fr", "Sa"],
        monthNames: ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"],
        firstDay: 1,
        format: "yyyy-mm-dd"
      },
      purchases: [],
       purchase: {
         id: "",
         statut: "",
         date: "",
          payment_due_days: 15,
         notes: "",
        supplier_id: "",
        warehouse_id: "",
        sales_tax_invoice_no: "",
        delivery_note_no: "",
        tax_rate: 0,
        TaxNet: 0,
        withholding_tax: 0,
        shipping: 0,
        discount: 0
      },
      total: 0,
      GrandTotal: 0,
      product: {
        id: "",
        code: "",
        stock: "",
        quantity: 1,
        discount: "",
        DiscountNet: "",
        discount_Method: "",
        name: "",
        no_unit:"",
        unitPurchase: "",
        purchase_unit_id: "",
        Net_cost: "",
        Total_cost: "",
        Unit_cost: "",
        company_rb_price: "",
        mrp_price: "",
        subtotal: "",
        product_id: "",
        detail_id: "",
        taxe: "",
        tax_percent: "",
        tax_method: "",
        product_variant_id: "",
        del: "",
        is_imei: "",
        imei_number:"",
      }
    };
  },
 computed: {
   ...mapGetters(["currentUserPermissions","currentUser"]),
    totalQuantity() {
      return (this.details || []).reduce((total, detail) => {
        if (!detail || detail.del === 1 || detail.no_unit === 0) return total;
        const quantity = Number(detail.quantity);
        return total + (Number.isFinite(quantity) ? quantity : 0);
      }, 0);
    },
    purchaseSummary() {
      const summary = (this.details || []).reduce((totals, detail) => {
        if (!detail || detail.del === 1) return totals;
        const quantity = Number(detail.quantity) || 0;
        const rbPrice = Number(detail.company_rb_price !== undefined
          ? detail.company_rb_price
          : detail.Unit_cost) || 0;
        totals.totalRpPrice += rbPrice * quantity;
        totals.totalTradeDiscount += (Number(detail.DiscountNet) || 0) * quantity;
        totals.netValueWithoutTax += (Number(detail.Net_cost) || 0) * quantity;
        totals.totalGst += (Number(detail.taxe) || 0) * quantity;
        totals.totalWht += (Number(detail.withholding_tax) || 0) * quantity;
        totals.totalFurtherDiscount += Math.max(Number(detail.further_discount_total) || 0, 0);
        return totals;
      }, {
        totalRpPrice: 0,
        totalTradeDiscount: 0,
        netValueWithoutTax: 0,
        totalGst: 0,
        totalWht: 0,
        totalFurtherDiscount: 0
      });
      summary.totalValueWithTax = summary.netValueWithoutTax + summary.totalGst;
      summary.invoiceTotal = summary.totalValueWithTax + summary.totalWht;
      return summary;
    },
    paymentDueDayOptions() {
      return [5, 10, 15, 20, 30].map(days => ({ value: days, text: `${days} days` }));
    },
    paymentDueDatePreview() {
      const date = String(this.purchase.date || '');
      const days = Number(this.purchase.payment_due_days);
      if (!date || !days) return '-';
      const dueDate = new Date(`${date}T12:00:00`);
      dueDate.setDate(dueDate.getDate() + days);
      return dueDate.toISOString().slice(0, 10);
    },
    selectedSupplier() {
      return this.suppliers.find(supplier => Number(supplier.id) === Number(this.purchase.supplier_id)) || null;
    },
    selectedSupplierOnInvoiceDiscounts() {
      if (!this.selectedSupplier || !Array.isArray(this.selectedSupplier.on_invoice_discounts)) {
        return [];
      }
      return this.selectedSupplier.on_invoice_discounts;
    },
    selectedSupplierFurtherDiscounts() {
      if (!this.selectedSupplier || !Array.isArray(this.selectedSupplier.further_discounts)) {
        return [];
      }
      return this.selectedSupplier.further_discounts;
    },
    furtherModalTotalDiscount() {
      const gross = Math.max(Number(this.furtherDetail.gross_grand_total) || 0, 0);
      const list = Array.isArray(this.furtherDetail.further_discounts) ? this.furtherDetail.further_discounts : [];
      const sum = list.reduce((total, item) => total + this.computeFurtherDiscountAmount(item, gross), 0);
      return Math.min(sum, gross);
    },
    furtherModalNetGrandTotal() {
      const gross = Math.max(Number(this.furtherDetail.gross_grand_total) || 0, 0);
      return Math.max(0, gross - this.furtherModalTotalDiscount);
    },
    furtherDateRanges() {
      const now = new Date();
      const y = now.getFullYear();
      const m = now.getMonth();
      const qStart = Math.floor(m / 3) * 3;
      return {
        "This Year": [new Date(y, 0, 1), new Date(y, 11, 31)],
        "Next 12 Months": [new Date(y, m, now.getDate()), new Date(y + 1, m, now.getDate())],
        "This Quarter": [new Date(y, qStart, 1), new Date(y, qStart + 3, 0)],
        "This Month": [new Date(y, m, 1), new Date(y, m + 1, 0)]
      };
    },
    onInvoiceDiscountBreakdown() {
      const map = {};
      (this.details || []).forEach(detail => {
        if (!detail || detail.del === 1) return;
        const qty = Math.max(Number(detail.quantity) || 0, 0);
        const rbPrice = Math.max(Number(detail.company_rb_price !== undefined ? detail.company_rb_price : detail.Unit_cost) || 0, 0);
        const list = Array.isArray(detail.on_invoice_discounts) ? detail.on_invoice_discounts : [];
        if (list.length > 0) {
          list.forEach(item => {
            const perUnit = this.computeOnInvoiceDiscountAmount(item, rbPrice);
            const total = perUnit * qty;
            if (total <= 0) return;
            const key = String(item.name || "On-Invoice Discount");
            if (!map[key]) map[key] = { name: key, amount: 0 };
            map[key].amount += total;
          });
        } else if ((Number(detail.DiscountNet) || 0) * qty > 0) {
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
        if (!detail || detail.del === 1) return;
        const gross = this.lineGrossGrandTotal(detail);
        const list = Array.isArray(detail.further_discounts) ? detail.further_discounts : [];
        list.forEach(item => {
          const amt = this.computeFurtherDiscountAmount(item, gross);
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
    selectedSupplierTermsText() {
      if (!this.selectedSupplier) return '';
      return this.selectedSupplier.credit_terms_mode === 'category'
        ? 'Category-specific credit terms are applied to this purchase. '
        : `Supplier default: ${Number(this.selectedSupplier.credit_days || 15)} days. `;
    },

   // Only validate lines that are visible & not marked for deletion
    activeBatchTrackedDetails() {
      if (!Array.isArray(this.details)) return [];
      return this.details.filter(d =>
        d && d.is_batch_tracked && d.no_unit !== 0 && d.del !== 1
      );
    },

    // True if any batch-tracked line has missing batches or a qty mismatch
    hasBatchValidationErrors() {
      return this.activeBatchTrackedDetails.some(d => {
        if (!Array.isArray(d.batches) || d.batches.length === 0) return true;
        return this.batchQtyMismatch(d);
      });
    },

    // First detail that failed batch validation — used for the banner
    firstBatchErrorDetail() {
      return this.activeBatchTrackedDetails.find(d => {
        if (!Array.isArray(d.batches) || d.batches.length === 0) return true;
        return this.batchQtyMismatch(d);
      }) || null;
    }
  },

  methods: {
    onSupplierChanged(providerId) {
      const supplier = this.suppliers.find(row => Number(row.id) === Number(providerId));
      if (supplier) this.purchase.payment_due_days = Number(supplier.credit_days || 15);
    },

       
    showModal() {
      this.$bvModal.show('open_scan');
      
    },

    onScan (decodedText, decodedResult) {
      const code = decodedText;
      this.search_input = code;
      this.search();
      this.$bvModal.hide('open_scan');
    },

    handleFocus() {
      this.focused = true
    },

    handleBlur() {
      this.focused = false
    },

    //--- Submit Validate Update Purchase
    Submit_Purchase() {
      if (this.SubmitProcessing) {
        return;
      }

      this.SubmitProcessing = true;
      // Block submission when any active batch-tracked line has missing
      // batches or batch quantities that don't sum to the line quantity.
      if (this.hasBatchValidationErrors) {
        this.SubmitProcessing = false;
        const d = this.firstBatchErrorDetail;
        const missing = d && (!Array.isArray(d.batches) || d.batches.length === 0);
        const msg = missing
          ? `${this.$t('Batch_Required_For_Item') || 'Add at least one batch for'}: ${d ? d.name : ''}`
          : this.$t('Batch_Qty_Mismatch');
        this.makeToast("danger", msg, this.$t("Failed"));
        return;
      }
      this.$refs.edit_purchase.validate().then(success => {
        if (!success) {
          this.SubmitProcessing = false;
          this.makeToast(
            "danger",
            this.$t("Please_fill_the_form_correctly"),
            this.$t("Failed")
          );
        } else {
          this.promptPurchaseSaveChoice();
        }
      }).catch(() => {
        this.SubmitProcessing = false;
      });
    },

    promptPurchaseSaveChoice() {
      this.SubmitProcessing = false;
      this.$swal({
        title: 'Save Purchase Invoice?',
        text: 'Save these invoice changes now, or continue adding products?',
        type: 'question',
        showCancelButton: true,
        allowOutsideClick: false,
        allowEscapeKey: false,
        confirmButtonColor: '#6f2dbd',
        cancelButtonColor: '#6c757d',
        confirmButtonText: 'Save Invoice',
        cancelButtonText: 'Add More Products'
      }).then(result => {
        if (result.value) {
          this.SubmitProcessing = true;
          this.Update_Purchase();
          return;
        }
        this.focusPurchaseProductEntry();
      });
    },

    focusPurchaseProductEntry() {
      this.$nextTick(() => {
        const input = this.$refs.product_autocomplete;
        if (input && !input.disabled) {
          input.scrollIntoView({ behavior: 'smooth', block: 'center' });
          input.focus();
          return;
        }
        const table = this.$el.querySelector('.purchase-products-table');
        if (table) table.scrollIntoView({ behavior: 'smooth', block: 'start' });
      });
    },
    //---Submit Validation Update Detail
    submit_Update_Detail() {
      this.$refs.Update_Detail_purchase.validate().then(success => {
        if (!success) {
          return;
        } else {
          this.Update_Detail();
        }
      });
    },

    //---Validate State Fields
    getValidationState({ dirty, validated, valid = null }) {
      return dirty || validated ? valid : null;
    },

    //------ Toast
    makeToast(variant, msg, title) {
      this.$root.$bvToast.toast(msg, {
        title: title,
        variant: variant,
        solid: true
      });
    },

    //------  Show Modal Update Detail Product
    Modal_Updat_Detail(detail) {
      NProgress.start();
      NProgress.set(0.1);
      this.detail = {
        name: detail.name,
        detail_id: detail.detail_id,
        gate_pass_item_id: detail.gate_pass_item_id || null,
        Unit_cost: detail.Unit_cost,
        company_rb_price: detail.company_rb_price,
        mrp_price: detail.mrp_price,
        unitPurchase: detail.unitPurchase,
        purchase_unit_id: detail.purchase_unit_id,
        tax_method: detail.tax_method,
        discount_Method: detail.discount_Method,
        discount: detail.discount,
        on_invoice_discounts: this.buildDetailOnInvoiceDiscounts(detail.on_invoice_discounts),
        quantity: detail.quantity,
        tax_percent: detail.tax_percent,
        is_imei: detail.is_imei,
        imei_number: detail.imei_number
      };

      setTimeout(() => {
        NProgress.done();
        this.$bvModal.show("form_Update_Detail");
      }, 1000);
    },

    //------ Submit Detail Product

    Update_Detail() {
      NProgress.start();
      NProgress.set(0.1);
      this.Submit_Processing_detail = true;
      for (var i = 0; i < this.details.length; i++) {
        if (this.details[i].detail_id === this.detail.detail_id) {
          this.details[i].tax_percent = this.detail.tax_percent;
          this.details[i].Unit_cost = this.detail.Unit_cost;
          this.details[i].company_rb_price = this.detail.Unit_cost;
          this.details[i].mrp_price = this.detail.mrp_price;
          this.details[i].quantity = this.detail.quantity;
          this.details[i].tax_method = this.detail.tax_method;
          const onInvoiceList = Array.isArray(this.detail.on_invoice_discounts)
            ? this.detail.on_invoice_discounts.map(item => ({
                purchase_discount_id: Number(item.purchase_discount_id),
                name: item.name,
                type: item.type === "percentage" ? "percentage" : "fixed",
                value: Math.max(Number(item.value) || 0, 0),
                amount: Number(this.computeOnInvoiceDiscountAmount(item, this.details[i].Unit_cost).toFixed(4))
              }))
            : [];
          this.$set(this.details[i], "on_invoice_discounts", onInvoiceList);
          if (onInvoiceList.length > 0) {
            this.details[i].discount_Method = "2";
            this.details[i].discount = Number(this.computeTotalOnInvoiceDiscounts(this.details[i], this.details[i].Unit_cost).toFixed(2));
          } else {
            this.details[i].discount_Method = this.detail.discount_Method;
            this.details[i].discount = this.detail.discount;
          }
          this.details[i].imei_number = this.detail.imei_number;

          this.recalculatePurchaseDetail(this.details[i]);

          this.$forceUpdate();
        }
      }
      this.Calcul_Total();

       setTimeout(() => {
        NProgress.done();
        this.Submit_Processing_detail = false;
        this.$bvModal.hide("form_Update_Detail");
      }, 1000);
    },

  // Search Products
    search(){

      if (this.timer) {
            clearTimeout(this.timer);
            this.timer = null;
      }

      const query = String(this.search_input || '').trim();
      if (query.length < 2) {
        return this.product_filter= [];
      }
      if (this.purchase.warehouse_id != "" &&  this.purchase.warehouse_id != null) {
        if (this.productsLoading) return;
        this.timer = setTimeout(() => {
          const q = query.toLowerCase();
          const exactMatches = this.products.filter(product => {
            const code = String(product.code || '');
            const barcode = String(product.barcode || '');
            return code === query || (barcode && barcode === query);
          });
          if (exactMatches.length === 1) {
            this.SearchProduct(exactMatches[0]);
          } else {
            this.product_filter = this.products.filter(product => {
              const name = String(product.name || '').toLowerCase();
              const code = String(product.code || '').toLowerCase();
              const barcode = String(product.barcode || '').toLowerCase();
              const altModel = String(product.alt_model_number || '').toLowerCase();
              return name.includes(q) || code.includes(q) || barcode.includes(q) || altModel.includes(q);
            });
          }
        }, 300);
      } else {
        this.makeToast(
          "warning",
          this.$t("SelectWarehouse"),
          this.$t("Warning")
        );
      }
    },

    //------  get Result Value Search Products

    getResultValue(result) {
      return result.code + " " + "(" + result.name + ")";
    },

    //------  Submit Search Products
    SearchProduct(result) {
      this.product = {};
      const existingDetail = this.details.find(detail => detail.code === result.code);
      if (existingDetail) {
        this.makeToast("warning", this.$t("AlreadyAdd"), this.$t("Warning"));
        this.scrollToDetail(existingDetail.detail_id);
      } else {
        this.product.code = result.code;
        this.product.quantity = 1;
        this.product.no_unit = 1;
        this.product.stock = result.qte_purchase;
        this.product.product_variant_id = result.product_variant_id;
        this.Get_Product_Details(result.id, result.product_variant_id);
      }

      this.search_input= '';
      this.$refs.product_autocomplete.value = "";
      this.product_filter = [];
    },

    //---------------------- Event Select Warehouse ------------------------------\\
    Selected_Warehouse(value) {
      this.search_input= '';
      this.product_filter = [];
      this.Get_Products_By_Warehouse(value);
    },

     //------------------------------------ Get Products By Warehouse -------------------------\\

    Get_Products_By_Warehouse(id) {
      if (!id) return;
      this.productsLoading = true;
      // Start the progress bar.
      NProgress.start();
      NProgress.set(0.1);
      axios
        .get("get_Products_by_warehouse/" + id + "?stock=" + 0 + "&product_service=" + 0)
        .then(response => {
          this.products = Array.isArray(response.data) ? response.data : [];
          this.productsLoading = false;
          NProgress.done();
          if (String(this.search_input || '').trim().length >= 2) this.search();
        })
        .catch(() => {
          this.productsLoading = false;
          NProgress.done();
        });
    },

    //----------------------------------------- Add Product -------------------------\\
    add_product() {
      if (this.details.length > 0) {
        this.Last_Detail_id();
      } else if (this.details.length === 0) {
        this.product.detail_id = 1;
      }
      this.details.unshift(this.product);

      const addedDetail = this.details[0];
      this.highlightDetail(addedDetail.detail_id);

      if(this.product.is_imei){
        this.Modal_Updat_Detail(this.product);
      }
    },

    //----------------------------------------- Locate a product row -------------------------\\
    scrollToDetail(detailId) {
      this.highlightDetail(detailId);
      this.$nextTick(() => {
        let row = this.$refs["purchase_detail_" + detailId];
        if (Array.isArray(row)) row = row[0];
        if (!row) return;

        if (typeof row.scrollIntoView === "function") {
          row.scrollIntoView({ behavior: "smooth", block: "center" });
        }
      });
    },

    highlightDetail(detailId) {
      this.highlightedDetailId = detailId;
      if (this.highlightTimer) clearTimeout(this.highlightTimer);
      this.highlightTimer = setTimeout(() => {
        this.highlightedDetailId = null;
        this.highlightTimer = null;
      }, 1800);
    },

    //----------------------------------------- Batch helpers (pharmacy) ------------\\
    add_batch(detail) {
      if (!detail.batches) this.$set(detail, 'batches', []);
      detail.batches.push({
        batch_no: '',
        expiry_date: '',
        mfg_date: '',
        qty: detail.batches.length === 0 ? Number(detail.quantity) || 0 : 0,
        unit_cost: Number(detail.Unit_cost) || 0
      });
    },
    // Locale-proof decimal input: allow digits + one separator, accept both "." and ","
    onBatchNumberInput(batchRow, field, raw) {
      let s = (raw == null ? '' : String(raw)).replace(',', '.');
      s = s.replace(/[^0-9.]/g, '');
      const firstDot = s.indexOf('.');
      if (firstDot !== -1) {
        s = s.slice(0, firstDot + 1) + s.slice(firstDot + 1).replace(/\./g, '');
      }
      this.$set(batchRow, field, s);
    },
    remove_batch(detail, idx) {
      if (!detail.batches) return;
      detail.batches.splice(idx, 1);
    },
    batchTotalQty(detail) {
      if (!detail || !Array.isArray(detail.batches)) return 0;
      return detail.batches.reduce((s, b) => s + (Number(b.qty) || 0), 0);
    },
    batchQtyMismatch(detail) {
      if (!detail || !detail.is_batch_tracked) return false;
      if (!Array.isArray(detail.batches) || detail.batches.length === 0) return false;
      return Math.abs(this.batchTotalQty(detail) - (Number(detail.quantity) || 0)) > 0.0001;
    },

    //-----------------------------------Verified QTY ------------------------------\\
    Verified_Qty(detail, id) {
      for (var i = 0; i < this.details.length; i++) {
        if (this.details[i].detail_id == id) {
          // Allow an empty value while the current quantity is being replaced.
          // Finalize_Qty restores the minimum if the field is left empty.
          if (detail.quantity === '' || detail.quantity === null) {
            this.Calcul_Total();
            this.$forceUpdate();
            return;
          }
          const quantity = Number(detail.quantity);
          if (!Number.isFinite(quantity) || quantity <= 0) {
            this.Calcul_Total();
            this.$forceUpdate();
            return;
          }
          this.$set(this.details[i], 'quantity', quantity);
          this.Calcul_Total();
          this.$forceUpdate();
          return;
        }
      }
    },

    Finalize_Qty(detail, id) {
      const quantity = Number(detail.quantity);
      if (!Number.isFinite(quantity) || quantity <= 0) {
        this.$set(detail, 'quantity', 1);
      }
      this.Verified_Qty(detail, id);
    },

    //-----------------------------------increment QTY ------------------------------\\

    increment(detail, id) {
      if (detail.is_gate_pass_item) return;
      for (var i = 0; i < this.details.length; i++) {
        if (this.details[i].detail_id == id) {
          this.formatNumber(this.details[i].quantity++, 2);
        }
      }
      this.$forceUpdate();
      this.Calcul_Total();
    },

    //-----------------------------------decrement QTY ------------------------------\\

    decrement(detail, id) {
      if (detail.is_gate_pass_item) return;
      for (var i = 0; i < this.details.length; i++) {
        if (this.details[i].detail_id == id) {
          if (detail.quantity - 1 > 0) {
            this.formatNumber(this.details[i].quantity--, 2);
          }
        }
      }
      this.$forceUpdate();
      this.Calcul_Total();
    },

    //---------- keyup OrderTax
    keyup_OrderTax() {
      if (isNaN(this.purchase.tax_rate)) {
        this.purchase.tax_rate = 0;
      } else if(this.purchase.tax_rate == ''){
         this.purchase.tax_rate = 0;
        this.Calcul_Total();
      }else {
        this.Calcul_Total();
      }
    },

    //---------- keyup Discount

    keyup_Discount() {
      if (isNaN(this.purchase.discount)) {
        this.purchase.discount = 0;
      } else if(this.purchase.discount == ''){
         this.purchase.discount = 0;
        this.Calcul_Total();
      }else {
        this.Calcul_Total();
      }
    },

    //---------- keyup Shipping

    keyup_Shipping() {
      if (isNaN(this.purchase.shipping)) {
        this.purchase.shipping = 0;
      } else if(this.purchase.shipping == ''){
         this.purchase.shipping = 0;
        this.Calcul_Total();
      }else {
        this.Calcul_Total();
      }
    },

    //------------------------------Formetted Numbers -------------------------\\
    formatNumber(number, dec) {
      number = Number(number) || 0;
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

    roundUpMoney(value) {
      const amount = Number(value) || 0;
      return Math.ceil(Number(amount.toFixed(6)));
    },

    discountMethodChanged() {
      this.detail.discount = 0;
    },

    Modal_Further_Discount(detail) {
      const grossGrandTotal = this.lineGrossGrandTotal(detail);
      this.furtherDetail = {
        detail_id: detail.detail_id,
        name: detail.name,
        gross_grand_total: grossGrandTotal,
        further_discounts: this.buildDetailFurtherDiscounts(detail.further_discounts)
      };
      this.$bvModal.show("form_Further_Discount");
    },

    Save_Further_Discount() {
      for (var i = 0; i < this.details.length; i++) {
        if (this.details[i].detail_id === this.furtherDetail.detail_id) {
          const gross = this.lineGrossGrandTotal(this.details[i]);
          const list = (this.furtherDetail.further_discounts || []).map(item => ({
            purchase_discount_id: Number(item.purchase_discount_id),
            name: item.name,
            condition_type: item.condition_type === "days" ? "days" : "qty",
            condition_value: item.condition_value !== "" && item.condition_value !== null && item.condition_value !== undefined
              ? Math.max(Number(item.condition_value) || 0, 0)
              : null,
            date_from: item.condition_type === "qty" && item.date_from ? String(item.date_from) : null,
            date_to: item.condition_type === "qty" && item.date_to ? String(item.date_to) : null,
            due_days: item.condition_type === "days" ? (Number(this.purchase.payment_due_days) || null) : null,
            type: item.type === "percentage" ? "percentage" : "fixed",
            value: Math.max(Number(item.value) || 0, 0),
            amount: Number(this.computeFurtherDiscountAmount(item, gross).toFixed(4))
          }));
          const total = Math.min(
            list.reduce((sum, item) => sum + (Number(item.amount) || 0), 0),
            gross
          );
          this.$set(this.details[i], "further_discounts", list);
          this.$set(this.details[i], "further_discount_total", Number(total.toFixed(2)));
          this.recalculatePurchaseDetail(this.details[i]);
          this.$forceUpdate();
          break;
        }
      }
      this.Calcul_Total();
      this.$bvModal.hide("form_Further_Discount");
    },

    buildDetailFurtherDiscounts(existingList) {
      const supplierDiscounts = this.selectedSupplierFurtherDiscounts || [];
      const existingMap = {};
      (existingList || []).forEach(item => {
        const id = Number(item.purchase_discount_id || item.id || 0);
        if (id > 0) existingMap[id] = item;
      });
      const purchaseYear = String(this.purchase.date || new Date().toISOString().slice(0, 10)).slice(0, 4);
      return supplierDiscounts.map(d => {
        const prev = existingMap[Number(d.id)];
        const nameLower = String(d.name || "").toLowerCase();
        const defaultConditionType =
          nameLower.includes("early") || nameLower.includes("payment") || nameLower.includes("collection") || nameLower.includes("day")
            ? "days"
            : "qty";
        const isAnnual = nameLower.includes("annual") || nameLower.includes("year");
        const dateFrom = prev && prev.date_from ? String(prev.date_from) : (isAnnual ? `${purchaseYear}-01-01` : "");
        const dateTo = prev && prev.date_to ? String(prev.date_to) : (isAnnual ? `${purchaseYear}-12-31` : "");
        return {
          purchase_discount_id: Number(d.id),
          name: d.name,
          condition_type: prev && (prev.condition_type === "days" || prev.condition_type === "qty")
            ? prev.condition_type
            : defaultConditionType,
          condition_value: prev && prev.condition_value !== undefined && prev.condition_value !== null
            ? Number(prev.condition_value)
            : "",
          date_from: dateFrom,
          date_to: dateTo,
          date_range: {
            startDate: dateFrom ? new Date(`${dateFrom}T12:00:00`) : null,
            endDate: dateTo ? new Date(`${dateTo}T12:00:00`) : null
          },
          due_days: prev && prev.due_days ? Number(prev.due_days) : (Number(this.purchase.payment_due_days) || 0),
          type: prev && prev.type === "percentage" ? "percentage" : "fixed",
          value: prev ? (Number(prev.value) || 0) : 0
        };
      });
    },

    toggleFurtherConditionType(disc) {
      disc.condition_type = disc.condition_type === "days" ? "qty" : "days";
    },

    formatPickerDate(dateVal) {
      if (!dateVal) return "";
      const d = new Date(dateVal);
      if (isNaN(d.getTime())) return "";
      const y = d.getFullYear();
      const m = String(d.getMonth() + 1).padStart(2, "0");
      const day = String(d.getDate()).padStart(2, "0");
      return `${y}-${m}-${day}`;
    },

    onFurtherDateRangeUpdate(disc, range) {
      disc.date_from = this.formatPickerDate(range && range.startDate);
      disc.date_to = this.formatPickerDate(range && range.endDate);
    },

    clearFurtherDateRange(disc) {
      disc.date_from = "";
      disc.date_to = "";
      disc.date_range = { startDate: null, endDate: null };
    },

    earlyPaymentTargetDate(earlyByDays) {
      const baseDate = String(this.purchase.date || "");
      const dueDays = Number(this.purchase.payment_due_days) || 0;
      const early = Math.max(Number(earlyByDays) || 0, 0);
      if (!baseDate || !dueDays) return "-";
      const effectiveDays = Math.max(0, dueDays - early);
      const dt = new Date(`${baseDate}T12:00:00`);
      dt.setDate(dt.getDate() + effectiveDays);
      return dt.toISOString().slice(0, 10);
    },

    computeFurtherDiscountAmount(item, grossGrandTotal) {
      const gross = Math.max(Number(grossGrandTotal) || 0, 0);
      const val = Math.max(Number(item && item.value) || 0, 0);
      if (item && item.type === "percentage") {
        return (gross * Math.min(val, 100)) / 100;
      }
      return val;
    },

    lineGrossGrandTotal(detail) {
      const quantity = Math.max(Number(detail && detail.quantity) || 0, 0);
      return this.pricingPreview(detail).netPayable * quantity;
    },

    lineGrandTotal(detail) {
      const gross = this.lineGrossGrandTotal(detail);
      const further = Math.min(Math.max(Number(detail && detail.further_discount_total) || 0, 0), gross);
      return Math.max(0, gross - further);
    },

    invoicePricePerUnit(detail) {
      const quantity = Number(detail && detail.quantity);
      if (!(quantity > 0)) return 0;
      return this.lineGrossGrandTotal(detail) / quantity;
    },

    buildDetailOnInvoiceDiscounts(existingList) {
      const supplierDiscounts = this.selectedSupplierOnInvoiceDiscounts || [];
      const existingMap = {};
      (existingList || []).forEach(item => {
        const id = Number(item.purchase_discount_id || item.id || 0);
        if (id > 0) existingMap[id] = item;
      });
      const purchaseYear = String(this.purchase.date || new Date().toISOString().slice(0, 10)).slice(0, 4);
      return supplierDiscounts.map(d => {
        const prev = existingMap[Number(d.id)];
        const nameLower = String(d.name || "").toLowerCase();
        const defaultConditionType =
          nameLower.includes("early") || nameLower.includes("payment") || nameLower.includes("collection") || nameLower.includes("day")
            ? "days"
            : "qty";
        const isAnnual = nameLower.includes("annual") || nameLower.includes("year");
        const dateFrom = prev && prev.date_from ? String(prev.date_from) : (isAnnual ? `${purchaseYear}-01-01` : "");
        const dateTo = prev && prev.date_to ? String(prev.date_to) : (isAnnual ? `${purchaseYear}-12-31` : "");
        return {
          purchase_discount_id: Number(d.id),
          name: d.name,
          condition_type: prev && (prev.condition_type === "days" || prev.condition_type === "qty")
            ? prev.condition_type
            : defaultConditionType,
          condition_value: prev && prev.condition_value !== undefined && prev.condition_value !== null
            ? Number(prev.condition_value)
            : "",
          date_from: dateFrom,
          date_to: dateTo,
          date_range: {
            startDate: dateFrom ? new Date(`${dateFrom}T12:00:00`) : null,
            endDate: dateTo ? new Date(`${dateTo}T12:00:00`) : null
          },
          due_days: prev && prev.due_days ? Number(prev.due_days) : (Number(this.purchase.payment_due_days) || 0),
          type: prev && prev.type === "percentage" ? "percentage" : "fixed",
          value: prev ? (Number(prev.value) || 0) : 0
        };
      });
    },

    toggleFurtherConditionType(disc) {
      disc.condition_type = disc.condition_type === "days" ? "qty" : "days";
    },

    formatPickerDate(dateVal) {
      if (!dateVal) return "";
      const d = new Date(dateVal);
      if (isNaN(d.getTime())) return "";
      const y = d.getFullYear();
      const m = String(d.getMonth() + 1).padStart(2, "0");
      const day = String(d.getDate()).padStart(2, "0");
      return `${y}-${m}-${day}`;
    },

    onFurtherDateRangeUpdate(disc, range) {
      disc.date_from = this.formatPickerDate(range && range.startDate);
      disc.date_to = this.formatPickerDate(range && range.endDate);
    },

    clearFurtherDateRange(disc) {
      disc.date_from = "";
      disc.date_to = "";
      disc.date_range = { startDate: null, endDate: null };
    },

    earlyPaymentTargetDate(earlyByDays) {
      const baseDate = String(this.purchase.date || "");
      const dueDays = Number(this.purchase.payment_due_days) || 0;
      const early = Math.max(Number(earlyByDays) || 0, 0);
      if (!baseDate || !dueDays) return "-";
      const effectiveDays = Math.max(0, dueDays - early);
      const dt = new Date(`${baseDate}T12:00:00`);
      dt.setDate(dt.getDate() + effectiveDays);
      return dt.toISOString().slice(0, 10);
    },

    computeOnInvoiceDiscountAmount(item, unitCost) {
      const rbPrice = Math.max(Number(unitCost) || 0, 0);
      const val = Math.max(Number(item && item.value) || 0, 0);
      if (item && item.type === "percentage") {
        return (rbPrice * Math.min(val, 100)) / 100;
      }
      return val;
    },

    computeTotalOnInvoiceDiscounts(detail, unitCost) {
      const rbPrice = Math.max(Number(unitCost) || 0, 0);
      const list = Array.isArray(detail && detail.on_invoice_discounts) ? detail.on_invoice_discounts : [];
      const sum = list.reduce((total, item) => total + this.computeOnInvoiceDiscountAmount(item, rbPrice), 0);
      return Math.min(sum, rbPrice);
    },

    pricingPreview(detail) {
      const rbPrice = Math.max(Number(detail && detail.Unit_cost) || 0, 0);
      const mrpWithoutTax = Math.max(Number(detail && detail.mrp_price) || 0, 0);
      const discountValue = Math.max(Number(detail && detail.discount) || 0, 0);
      const gstRate = Math.max(Number(this.purchase.tax_rate) || 0, 0);
      const withholdingRate = Math.max(Number(this.withholding_tax_rate) || 0, 0);
      const hasOnInvoice = Array.isArray(detail && detail.on_invoice_discounts) && detail.on_invoice_discounts.length > 0;
      let tradeDiscount = hasOnInvoice
        ? this.computeTotalOnInvoiceDiscounts(detail, rbPrice)
        : (detail && detail.discount_Method == "1"
            ? (rbPrice * discountValue) / 100
            : discountValue);
      tradeDiscount = Math.min(tradeDiscount, rbPrice);
      const netValue = this.roundUpMoney(rbPrice - tradeDiscount);
      const gstAmount = this.roundUpMoney((rbPrice * gstRate) / 100);
      const totalWithTax = this.roundUpMoney(netValue + gstAmount);
      const mrpWithTax = mrpWithoutTax > 0
        ? this.roundUpMoney(mrpWithoutTax + (mrpWithoutTax * gstRate) / 100)
        : 0;
      const withholdingAmount = this.roundUpMoney((netValue * withholdingRate) / 100);

      return {
        tradeDiscount,
        netValue,
        gstAmount,
        totalWithTax,
        mrpWithTax,
        withholdingAmount,
        netPayable: this.roundUpMoney(totalWithTax + withholdingAmount)
      };
    },

    recalculatePurchaseDetail(detail) {
      const rbPrice = Math.max(Number(detail.company_rb_price !== undefined
        ? detail.company_rb_price
        : detail.Unit_cost) || 0, 0);
      const discountValue = Math.max(Number(detail.discount) || 0, 0);
      const taxRate = Math.max(Number(this.purchase.tax_rate) || 0, 0);
      const hasOnInvoice = Array.isArray(detail.on_invoice_discounts) && detail.on_invoice_discounts.length > 0;
      let tradeDiscount;
      if (hasOnInvoice) {
        detail.on_invoice_discounts.forEach(item => {
          item.amount = Number(this.computeOnInvoiceDiscountAmount(item, rbPrice).toFixed(4));
        });
        tradeDiscount = this.computeTotalOnInvoiceDiscounts(detail, rbPrice);
        detail.discount_Method = "2";
        detail.discount = Number(tradeDiscount.toFixed(2));
      } else {
        tradeDiscount = detail.discount_Method == "1"
          ? (rbPrice * discountValue) / 100
          : discountValue;
      }
      tradeDiscount = Math.min(tradeDiscount, rbPrice);

      detail.company_rb_price = rbPrice;
      detail.Unit_cost = rbPrice;
      detail.DiscountNet = tradeDiscount;
      detail.Net_cost = this.roundUpMoney(rbPrice - tradeDiscount);
      detail.tax_percent = taxRate;
      detail.tax_method = "1";
      detail.taxe = this.roundUpMoney((rbPrice * taxRate) / 100);
      detail.withholding_tax = this.roundUpMoney(detail.Net_cost * (this.withholding_tax_rate / 100));
      detail.Total_cost = this.roundUpMoney(detail.Net_cost + detail.taxe);
      detail.subtotal = (Number(detail.quantity) || 0) * detail.Total_cost;
      if (Array.isArray(detail.further_discounts) && detail.further_discounts.length > 0) {
        const grossGrand = this.roundUpMoney(detail.Total_cost + detail.withholding_tax) * (Number(detail.quantity) || 0);
        detail.further_discounts.forEach(item => {
          item.amount = Number(this.computeFurtherDiscountAmount(item, grossGrand).toFixed(4));
        });
        const totalFurther = Math.min(
          detail.further_discounts.reduce((sum, item) => sum + (Number(item.amount) || 0), 0),
          grossGrand
        );
        this.$set(detail, "further_discount_total", Number(totalFurther.toFixed(2)));
      }
    },

    //-----------------------------------------Calcul Total ------------------------------\\
    Calcul_Total() {
      this.total = 0;
      let salesTaxTotal = 0;
      let withholdingTaxTotal = 0;
      let furtherDiscountTotal = 0;
      for (var i = 0; i < this.details.length; i++) {
        this.recalculatePurchaseDetail(this.details[i]);
        var tax = (Number(this.details[i].taxe) || 0) * this.details[i].quantity;
        var wht = (Number(this.details[i].withholding_tax) || 0) * this.details[i].quantity;
        furtherDiscountTotal += Math.max(Number(this.details[i].further_discount_total) || 0, 0);
        this.details[i].subtotal = parseFloat(
          this.details[i].quantity * this.details[i].Net_cost + tax
        );
        salesTaxTotal += tax;
        withholdingTaxTotal += wht;
        this.total = parseFloat(this.total + this.details[i].subtotal);
      }

      const total_without_discount = parseFloat(
        this.total - this.purchase.discount
      );
      this.purchase.TaxNet = this.roundUpMoney(salesTaxTotal);
      this.purchase.withholding_tax = this.roundUpMoney(withholdingTaxTotal);
      this.GrandTotal = Math.max(0, this.roundUpMoney(
        total_without_discount + withholdingTaxTotal + (Number(this.purchase.shipping) || 0)
      ));
    },

    //-----------------------------------Delete Detail Product ------------------------------\\
    delete_Product_Detail(id) {
      for (var i = 0; i < this.details.length; i++) {
        if (id === this.details[i].detail_id) {
          this.details.splice(i, 1);
          this.Calcul_Total();
        }
      }
    },

    //-----------------------------------Verified Detail Qty If Null ------------------------------\\

    verifiedForm() {
      if (this.details.length <= 0) {
        this.makeToast(
          "warning",
          this.$t("AddProductToList"),
          this.$t("Warning")
        );
        return false;
      } else {
        var count = 0;
        for (var i = 0; i < this.details.length; i++) {
          if (
            this.details[i].quantity == "" ||
            this.details[i].quantity === 0
          ) {
            count += 1;
          }
        }

        if (count > 0) {
          this.makeToast("warning", this.$t("AddQuantity"), this.$t("Warning"));
          return false;
        } else {
          return true;
        }
      }
    },

    //--------------------------------- Update Purchase -------------------------\\
    Update_Purchase() {
      if (this.verifiedForm()) {
        this.SubmitProcessing = true;
        // Start the progress bar.
        NProgress.start();
        NProgress.set(0.1);
        let id = this.$route.params.id;
        axios
         .put(`purchases/${id}`, {
           date: this.purchase.date,
            payment_due_days: this.purchase.payment_due_days,
           supplier_id: this.purchase.supplier_id,
            warehouse_id: this.purchase.warehouse_id,
            sales_tax_invoice_no: this.purchase.sales_tax_invoice_no || null,
            delivery_note_no: this.purchase.delivery_note_no || null,
            statut: this.purchase.statut,
            notes: this.purchase.notes,
            tax_rate: this.purchase.tax_rate?this.purchase.tax_rate:0,
            TaxNet: this.purchase.TaxNet?this.purchase.TaxNet:0,
            withholding_tax: this.purchase.withholding_tax?this.purchase.withholding_tax:0,
            discount: this.purchase.discount?this.purchase.discount:0,
            shipping: this.purchase.shipping?this.purchase.shipping:0,
            GrandTotal: this.GrandTotal,
            details: this.details
          })
          .then(response => {
            // Complete the animation of theprogress bar.
            NProgress.done();
            this.makeToast(
              "success",
              this.$t("Successfully_Updated"),
              this.$t("Success")
            );

            this.SubmitProcessing = false;
            this.$router.push({ name: "index_purchases" });
          })
          .catch(error => {
            // Complete the animation of theprogress bar.
            NProgress.done();
            this.makeToast("danger", this.$t("InvalidData"), this.$t("Failed"));
            this.SubmitProcessing = false;
          });
      } else {
        this.SubmitProcessing = false;
      }
    },

    //-------------------------------- Get Last Detail Id -------------------------\\
    Last_Detail_id() {
      const highestDetailId = this.details.reduce((highest, detail) => {
        return Math.max(highest, Number(detail.detail_id) || 0);
      }, 0);
      this.product.detail_id = highestDetailId + 1;
    },

    //---------------------------------get Product Details ------------------------\\

    Get_Product_Details(product_id, variant_id) {
      const wid = this.purchase && this.purchase.warehouse_id ? this.purchase.warehouse_id : null;
      const url = wid
        ? `/show_product_data/${product_id}/${variant_id}/${wid}?purchase_pricing=1`
        : `/show_product_data/${product_id}/${variant_id}?purchase_pricing=1`;

      axios.get(url).then(response => {
        this.product.del = 0;
        this.product.id = 0;
        this.product.discount           = response.data.discount;
        this.product.DiscountNet        = response.data.DiscountNet;
        this.product.discount_Method    = response.data.discount_method;
        this.product.product_id = response.data.id;
        this.product.name = response.data.name;
        this.product.Net_cost = response.data.Net_cost;
        this.product.Unit_cost = response.data.Unit_cost;
        this.product.company_rb_price = Number(response.data.company_rb_price || response.data.Unit_cost) || 0;
        this.product.mrp_price = Number(response.data.mrp_price) || 0;
        this.product.taxe = response.data.tax_cost;
        this.product.tax_method = response.data.tax_method;
        this.product.tax_percent = response.data.tax_percent;
        this.product.unitPurchase = response.data.unitPurchase;
        this.product.purchase_unit_id = response.data.purchase_unit_id;
        this.product.is_imei = response.data.is_imei;
        this.product.imei_number = '';
        this.product.is_batch_tracked = !!response.data.is_batch_tracked;
        this.$set(this.product, 'batches', []);
        this.product.warehouse_location = response.data.warehouse_location
          ? (response.data.warehouse_location.name
              ? `${response.data.warehouse_location.code} - ${response.data.warehouse_location.name}`
              : response.data.warehouse_location.code)
          : null;
        this.add_product();
        this.Calcul_Total();
      });
    },

    //---------------------------------------Get Elements Purchase ------------------------------\\
    GetElements() {
      let id = this.$route.params.id;
      axios
        .get(`purchases/${id}/edit`)
       .then(response => {
         this.purchase = response.data.purchase;
          this.purchase.payment_due_days = Number(this.purchase.payment_due_days || 15);
         this.details = response.data.details;
          this.suppliers = response.data.suppliers;
          this.warehouses = response.data.warehouses;
          this.linked_gate_passes = response.data.gate_passes || [];
          this.managed_taxes = response.data.managed_taxes || [];
          const wht = this.managed_taxes.find(t => t.code === 'WHT' && t.calculation_type === 'percentage');
          this.withholding_tax_rate = wht ? (parseFloat(wht.rate) || 0) : 0;
          this.Get_Products_By_Warehouse(this.purchase.warehouse_id);
          this.Calcul_Total();
          this.isLoading = false;
        })
        .catch(response => {
          setTimeout(() => {
            this.isLoading = false;
          }, 500);
        });
    }
  },

  //----------------------------- Created function-------------------
  created() {
    this.GetElements();
  },

  beforeDestroy() {
    if (this.timer) clearTimeout(this.timer);
    if (this.highlightTimer) clearTimeout(this.highlightTimer);
  }
};
</script>

<style>

  .purchase-detail-dialog {
    width: calc(100% - 32px);
    max-width: 1200px !important;
  }

  .further-discount-date-picker .vue-daterange-picker {
    width: 100%;
    display: block;
  }

  .further-discount-date-picker .reportrange-text {
    border: none !important;
    padding: 0 !important;
    background: transparent !important;
  }

  .further-discount-date-btn {
    height: 31px;
    border-color: #ced4da !important;
    background: #ffffff !important;
    color: #334155 !important;
    font-size: 0.82rem;
    font-weight: 500;
  }

  .further-discount-date-picker .daterangepicker {
    z-index: 2050 !important;
  }

  .input-with-icon {
    display: flex;
    align-items: center;
  }

  .scan-icon {
    width: 50px; /* Adjust size as needed */
    height: 50px;
    margin-right: 8px; /* Adjust spacing as needed */
    cursor: pointer;
  }

  .purchase-row-highlight > td {
    animation: purchase-row-pulse 1.8s ease-out;
  }

  .purchase-products-table {
    min-width: 1900px;
  }

  .purchase-products-table .purchase-quantity-column {
    width: 126px;
    min-width: 126px;
  }

  .purchase-quantity-control {
    display: grid;
    grid-template-columns: 32px minmax(54px, 1fr) 32px;
    width: 118px;
    overflow: hidden;
    border-radius: 5px;
  }

  .purchase-quantity-control .purchase-quantity-button {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 36px !important;
    min-width: 32px;
    padding: 0;
    border-radius: 0;
    font-size: 18px;
    line-height: 1;
  }

  .purchase-quantity-control .purchase-quantity-input {
    width: 100%;
    min-width: 0;
    height: 36px;
    padding: 4px 6px;
    border-radius: 0;
    text-align: center;
  }

  .purchase-quantity-control .purchase-quantity-input::-webkit-outer-spin-button,
  .purchase-quantity-control .purchase-quantity-input::-webkit-inner-spin-button {
    margin: 0;
    appearance: none;
  }

  .purchase-quantity-control .purchase-quantity-input[type='number'] {
    -moz-appearance: textfield;
  }

  .discount-percentage-input {
    max-width: 210px;
  }

  @keyframes purchase-row-pulse {
    0%, 35% {
      background-color: rgba(102, 84, 241, 0.22);
      box-shadow: inset 0 2px 0 rgba(102, 84, 241, 0.55), inset 0 -2px 0 rgba(102, 84, 241, 0.55);
    }
    100% {
      background-color: transparent;
      box-shadow: none;
    }
  }
</style>
