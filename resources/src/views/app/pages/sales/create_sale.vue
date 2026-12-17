<template>
  <div :class="['main-content', 'sale-with-customer-sidebar', { 'customer-sidebar-open': customerSidebarVisible }]">
    <breadcumb :page="$t('AddSale')" :folder="$t('ListSales')"/>
    <div v-if="isLoading" class="loading_page spinner spinner-primary mr-3"></div>

    <validation-observer ref="create_sale" v-if="!isLoading">
      <b-form @submit.prevent="Submit_Sale">
        <b-row>
          <b-col lg="12" md="12" sm="12">
            <b-card>
              <b-row>
                <b-col v-if="exchange" md="12">
                  <b-alert show variant="info">
                    <strong>Exchange step 2 of 2:</strong>
                    select the replacement product. Return {{ exchange.sale_return_ref }} provides
                    {{ currentUser.currency }} {{ formatNumber(exchange.credit, 2) }} credit.
                    <span v-if="exchangeDifference > 0" class="ml-1 font-weight-bold">
                      Customer difference: {{ currentUser.currency }} {{ formatNumber(exchangeDifference, 2) }}.
                    </span>
                    <span v-else-if="exchangeDifference < 0" class="ml-1 font-weight-bold">
                      Remaining customer credit: {{ currentUser.currency }} {{ formatNumber(Math.abs(exchangeDifference), 2) }}.
                    </span>
                  </b-alert>
                </b-col>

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
                        v-model="sale.date"
                      ></b-form-input>
                      <b-form-invalid-feedback
                        id="OrderTax-feedback"
                      >{{ validationContext.errors[0] }}</b-form-invalid-feedback>
                    </b-form-group>
                  </validation-provider>
                </b-col>


                <!-- Customer -->
                <b-col lg="4" md="4" sm="12" class="mb-3">
                  <validation-provider name="Customer" :rules="{ required: true}">
                    <b-form-group slot-scope="{ valid, errors }" :label="$t('Customer') + ' ' + '*'">
                      <b-input-group class="category-input-group">
                        <v-select
                          :class="{'is-invalid': !!errors.length}"
                          :state="errors[0] ? false : (valid ? true : null)"
                          v-model="selectedClientId"
                          :disabled="!!exchange"
                          @input="Selected_customer"
                          @search="SearchCustomers"
                          :reduce="label => label.value"
                          :filterable="false"
                          :loading="customersLoading"
                          :placeholder="$t('Choose_Customer')"
                          :options="customerOptions"
                        />
                        <b-input-group-append v-if="canOpenCustomerModal && !exchange">
                          <b-button
                            variant="primary"
                            @click="Open_Customer_Modal"
                            :title="customerModalTitle"
                            class="category-add-btn"
                          >
                            <lucide-icon :name="selectedClientId ? 'pencil' : 'plus'" />
                          </b-button>
                        </b-input-group-append>
                        <b-input-group-append v-if="selectedClientId">
                          <b-button
                            variant="outline-info"
                            @click="customerSidebarVisible = true"
                            title="View Customer Info"
                            class="category-add-btn"
                          >
                            <lucide-icon name="info" />
                          </b-button>
                        </b-input-group-append>
                      </b-input-group>
                      <b-form-invalid-feedback>{{ errors[0] }}</b-form-invalid-feedback>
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
                        :disabled="!!exchange || details.length > 0"
                        @input="Selected_Warehouse"
                        v-model="sale.warehouse_id"
                        :reduce="label => label.value"
                        :placeholder="$t('Choose_Warehouse')"
                        :options="warehouses.map(warehouses => ({label: warehouses.name, value: warehouses.id}))"
                      />
                      <b-form-invalid-feedback>{{ errors[0] }}</b-form-invalid-feedback>
                    </b-form-group>
                  </validation-provider>
                </b-col>

                <!-- Sales Agent -->
                <b-col lg="4" md="4" sm="12" class="mb-3">
                  <validation-provider name="Sales Agent">
                    <b-form-group slot-scope="{ valid, errors }" :label="$t('Sales_Agent')">
                      <v-select
                        :class="{'is-invalid': !!errors.length}"
                        :state="errors[0] ? false : (valid ? true : null)"
                        v-model="sale.sales_agent_id"
                        :reduce="label => label.value"
                        :placeholder="$t('PleaseSelect')"
                        :options="sales_agents.map(ag => ({label: ag.name, value: ag.id}))"
                      />
                      <b-form-invalid-feedback>{{ errors[0] }}</b-form-invalid-feedback>
                    </b-form-group>
                  </validation-provider>
                </b-col>

                <!-- Transaction Type -->
                <b-col lg="4" md="4" sm="12" class="mb-3">
                  <validation-provider name="Transaction Type" :rules="{ required: true }">
                    <b-form-group slot-scope="{ valid, errors }" label="Transaction Type *">
                      <v-select
                        :class="{'is-invalid': !!errors.length}"
                        :state="errors[0] ? false : (valid ? true : null)"
                        :disabled="details.length > 0"
                        v-model="sale.transaction_type"
                        :reduce="option => option.value"
                        :options="[
                          { label: 'Order', value: 'order' },
                          { label: 'Sale', value: 'sale' }
                        ]"
                        :clearable="false"
                        @input="Selected_Transaction_Type"
                      />
                      <b-form-invalid-feedback>{{ errors[0] }}</b-form-invalid-feedback>
                    </b-form-group>
                  </validation-provider>
                </b-col>

                <b-col v-if="selectedClientId" cols="12" class="mb-3">
                  <div class="customer-previous-balance">
                    <span class="customer-previous-balance-label">Total Previous Balance</span>
                    <strong v-if="selectedClientCreditLoading">
                      <span class="spinner sm spinner-primary mr-1"></span>
                      Loading...
                    </strong>
                    <strong v-else class="customer-previous-balance-amount">
                      {{ currentUser.currency }} {{ formatNumber(selectedClientPreviousBalance, 2) }}
                    </strong>
                    <div v-if="!selectedClientCreditLoading" class="customer-balance-breakdown">
                      <span>
                        Opening balance:
                        <strong>{{ currentUser.currency }} {{ formatNumber(selectedClientOpeningBalance, 2) }}</strong>
                      </span>
                      <span>
                        Previous invoice due:
                        <strong>{{ currentUser.currency }} {{ formatNumber(selectedClientInvoiceBalance, 2) }}</strong>
                      </span>
                    </div>
                    <div
                      v-if="!selectedClientCreditLoading && selectedClientOutstandingSales.length"
                      class="customer-balance-references"
                    >
                      <span>Sale reference:</span>
                      <router-link
                        v-for="invoice in selectedClientOutstandingSales"
                        :key="invoice.id"
                        :to="{ name: 'detail_sale', params: { id: invoice.id } }"
                        target="_blank"
                        class="customer-balance-reference"
                        :title="'Open ' + invoice.reference"
                      >
                        {{ invoice.reference }} ({{ currentUser.currency }} {{ formatNumber(invoice.outstanding_amount, 2) }})
                      </router-link>
                    </div>
                  </div>
                </b-col>

                <b-col v-if="selectedClientHasZeroCreditLimit" cols="12" class="mb-3">
                  <div class="sale-credit-limit-action">
                    <div>
                      <strong>This customer has no credit limit.</strong>
                      <div class="small text-muted">
                        Unpaid items cannot be shipped until an authorized user adds a credit limit.
                      </div>
                    </div>
                    <div v-if="canUpdateCustomerCreditLimit" class="sale-credit-limit-controls">
                      <b-button
                        v-if="!creditLimitEditorOpen"
                        type="button"
                        size="sm"
                        variant="outline-primary"
                        @click="openCreditLimitEditor"
                      >
                        Add Credit Limit
                      </b-button>
                      <template v-else>
                        <b-input-group size="sm" :prepend="currentUser && currentUser.currency ? currentUser.currency : ''">
                          <b-form-input
                            v-model="creditLimitAmount"
                            type="number"
                            min="0.01"
                            step="0.01"
                            placeholder="Enter credit limit"
                            :disabled="creditLimitSaving"
                            @keyup.enter="saveInitialCreditLimit"
                          />
                        </b-input-group>
                        <b-button type="button" size="sm" variant="primary" :disabled="creditLimitSaving" @click="saveInitialCreditLimit">
                          <span v-if="creditLimitSaving" class="spinner sm spinner-white mr-1"></span>
                          Save
                        </b-button>
                        <b-button type="button" size="sm" variant="light" :disabled="creditLimitSaving" @click="closeCreditLimitEditor">Cancel</b-button>
                      </template>
                    </div>
                    <small v-else class="text-muted">You do not have permission to add customer credit.</small>
                    <div v-if="creditLimitError" class="text-danger small w-100">{{ creditLimitError }}</div>
                  </div>
                </b-col>

                   <!-- Product -->
                <b-col md="12" class="mb-5">
                  <h6>{{$t('ProductName')}}</h6>
                 
                  <div id="autocomplete" class="autocomplete">
                    <div class="input-with-icon">
                      <img src="/assets_setup/scan.png" alt="Scan" class="scan-icon" @click="showModal">
                    <input 
                     placeholder="Search Product by Model Number"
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

                <!-- order products  -->
                <b-col md="12" class="mb-4">
                  <h5>{{$t('order_products')}} *</h5>
                  <div class="table-responsive">
                    <table class="table table-hover">
                      <thead class="bg-gray-300">
                        <tr>
                          <th scope="col">#</th>
                          <th scope="col">{{$t('ProductName')}}</th>
                          <th scope="col">{{$t('Net_Unit_Price')}}</th>
                          <th scope="col">{{$t('CurrentStock')}}</th>
                          <th scope="col">{{$t('Qty')}}</th>
                          <th scope="col">Actual Price</th>
                          <th scope="col">{{$t('Discount')}}</th>
                          <th scope="col">{{$t('Tax')}}</th>
                          <th scope="col">{{$t('SubTotal')}}</th>
                          <th scope="col" class="text-center">
                            <lucide-icon class="text-25" name="x" />
                          </th>
                        </tr>
                      </thead>
                      <tbody>
                        <tr v-if="details.length <=0">
                          <td colspan="10">{{$t('NodataAvailable')}}</td>
                        </tr>
                        <template v-for="detail in details">
                        <tr :key="'row-' + detail.detail_id">
                          <td >{{detail.detail_id}}</td>
                          <td>
                            <span>{{detail.name}}</span>
                            <br>
                            <span class="badge badge-success">{{detail.code}}</span>
                            <div v-if="detail.warehouse_location" class="text-muted mt-1" style="font-size: 12px;">
                              {{ $t('Warehouse_Locations') }}: <strong>{{ detail.warehouse_location }}</strong>
                            </div>
                            <div v-if="detail.is_batch_tracked" class="mt-1">
                              <span class="badge" style="background: #eef2ff; color: #4f46e5; font-weight: 600; letter-spacing: 0.3px;">
                                <lucide-icon name="package" style="margin-right: 3px;" />{{ $t('Batches') || 'Batches' }}
                              </span>
                            </div>
                            <div
                              v-for="targetDiscount in (detail.target_discounts || [])"
                              :key="'target-discount-' + detail.detail_id + '-' + targetDiscount.target_line_id"
                              class="mt-2 p-2"
                              style="background:#ecfdf5;border:1px solid #a7f3d0;border-radius:6px;color:#065f46;font-size:11px;line-height:1.45;"
                            >
                              <strong>Company Further Discount: {{ currentUser.currency }} {{ formatNumber(targetDiscount.rate_per_unit, 2) }} / unit</strong>
                              <span class="d-block">{{ targetDiscount.supplier }} · {{ targetDiscount.target_name }}</span>
                              <span class="d-block">Accrued before this sale: {{ currentUser.currency }} {{ formatNumber(targetDiscount.accrued_amount, 2) }}</span>
                              <span class="d-block">{{ targetDiscountSaleLabel() }}: {{ currentUser.currency }} {{ formatNumber(targetDiscountCurrentSale(detail,targetDiscount), 2) }}</span>
                              <span class="d-block text-muted">Information only — sale price and customer ledger stay unchanged.</span>
                            </div>
                          </td>
                          <td>
                            <div class="d-flex align-items-center">
                              <div class="mr-2">
                                <span>{{currentUser.currency}} {{formatNumber(detail.Net_price, 3)}}</span>
                                <small
                                  v-if="detail.min_price && detail.Net_price < detail.min_price"
                                  class="text-danger d-block"
                                >{{ $t('Price_below_min_not_allowed') }}</small>
                              </div>
                              <v-select
                                class="ml-2"
                                :options="[
                                  {label: $t('Al-Madina Price'), value: 'retail'},
                                  {label: $t('Wholesale Price'), value: 'wholesale'}
                                ]"
                                :reduce="opt => opt.value"
                                v-model="detail.price_type"
                                style="min-width: 160px"
                                @input="val => onChangePriceType(detail, val)"
                              />
                            </div>
                          </td>
                          <td>
                            <span class="badge badge-warning" v-if="detail.product_type == 'is_service'">----</span>
                            <span class="badge badge-warning" v-else>{{detail.stock}} {{detail.unitSale}}</span>
                          </td>
                          <td>
                            <div class="quantity">
                              <b-input-group>
                                <b-input-group-prepend>
                                  <span
                                    class="btn btn-primary btn-sm"
                                    @click="decrement(detail ,detail.detail_id)"
                                  >-</span>
                                </b-input-group-prepend>
                                <input
                                  class="form-control"
                                  @input="Verified_Qty(detail,detail.detail_id)"
                                  :min="0.00"
                                  :max="sale.transaction_type === 'order' ? null : detail.stock"
                                  v-model.number="detail.quantity"
                                >
                                <b-input-group-append>
                                  <span
                                    class="btn btn-primary btn-sm"
                                    @click="increment(detail ,detail.detail_id)"
                                  >+</span>
                                </b-input-group-append>
                              </b-input-group>
                            </div>
                          </td>
                          <td>{{currentUser.currency}} {{formatNumber(detail.Unit_price, 3)}}</td>
                          <td>{{currentUser.currency}} {{formatNumber(detail.DiscountNet * detail.quantity, 2)}}</td>
                          <td>
                            <b-form-select
                              v-if="hasManagedTaxConfiguration"
                              v-model="detail.gst_option"
                              :options="gstOptionsForLine(detail)"
                              :disabled="!canOverrideManagedTaxes"
                              size="sm"
                              class="line-gst-select mb-1"
                              @change="onRowGstOptionChange(detail)"
                            />
                            <template v-if="managedTaxesForLine(detail).length">
                              <div v-for="tax in managedTaxesForLine(detail)" :key="tax.tax_id + '-' + tax.price_type_code" class="managed-tax-line">
                                <strong>{{ tax.tax_code }}</strong>
                                <span v-if="tax.calculation_type === 'percentage'">{{ formatNumber(Number(tax.rate), 2) }}%</span>
                                <span v-else>{{ currentUser.currency }} {{ formatNumber(Number(tax.rate), 2) }}</span>
                                <small class="d-block text-muted">{{ tax.price_type_name }} · {{ tax.behavior }}</small>
                                <span :class="tax.behavior === 'deductive' ? 'text-danger' : 'text-success'">
                                  {{ tax.behavior === 'deductive' ? '-' : '' }}{{ currentUser.currency }} {{ formatNumber(Number(tax.tax_amount), 2) }}
                                </span>
                              </div>
                            </template>
                            <span v-else-if="!hasManagedTaxConfiguration">{{currentUser.currency}} {{formatNumber(detail.taxe * detail.quantity, 2)}}</span>
                          </td>
                          <td>{{currentUser.currency}} {{formatNumber(managedLineTotal(detail), 2)}}</td>
                          <td>
                            <lucide-icon class="text-25 text-success cursor-pointer" name="pencil" v-if="currentUserPermissions && currentUserPermissions.includes('edit_product_sale')" @click="Modal_Updat_Detail(detail)" />
                            <lucide-icon class="text-25 text-danger cursor-pointer" name="x" @click="delete_Product_Detail(detail.detail_id)" />
                          </td>
                        </tr>

                        <!-- Batch selection row for batch-tracked products -->
                        <tr v-if="detail.is_batch_tracked && sale.transaction_type === 'sale'" :key="'batches-' + detail.detail_id" style="background: transparent;">
                          <td colspan="10" style="padding: 0; border-top: 0;">
                            <div style="margin: 6px 8px 14px 8px; border: 1px solid #e0e7ff; border-radius: 10px; overflow: hidden; background: linear-gradient(180deg, #f8faff 0%, #ffffff 100%);">
                              <div style="display: flex; align-items: center; justify-content: space-between; padding: 8px 14px; background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%); color: #fff; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.3px;">
                                <div style="display: flex; align-items: center; gap: 8px;">
                                  <lucide-icon name="package" />
                                  <span>{{ $t('Batches') || 'Batches' }}</span>
                                  <span style="background: rgba(255,255,255,0.22); padding: 1px 8px; border-radius: 10px; font-size: 10px; font-weight: 600;">
                                    {{ (detail.batches || []).length }} {{ $t('items') || 'items' }}
                                    <span v-if="(detail.batches || []).length" style="margin-left: 4px;">
                                      · {{ $t('Total') }}: {{ formatNumber(batch_total_qty(detail), 2) }} / {{ formatNumber(Number(detail.quantity) || 0, 2) }}
                                    </span>
                                  </span>
                                </div>
                                <button
                                  type="button"
                                  @click="add_batch_to_detail(detail)"
                                  style="padding: 4px 10px; font-size: 11px; font-weight: 600; background: #ffffff; color: #4f46e5; border: none; border-radius: 6px; cursor: pointer; display: inline-flex; align-items: center;"
                                >
                                  <lucide-icon name="plus" style="margin-right: 4px;" />{{ $t('Add') || 'Add' }}
                                </button>
                              </div>

                              <div v-if="detail.batches_loading" style="padding: 10px 14px; text-align: center; color: #6b7280; font-size: 12px;">
                                <div class="spinner sm spinner-primary" style="display: inline-block; margin-right: 8px;"></div>
                                {{ $t('Loading') || 'Loading...' }}
                              </div>

                              <div v-else-if="!(detail.available_batches && detail.available_batches.length)" style="padding: 12px 14px; text-align: center; color: #b91c1c; font-size: 12px; background: #fef2f2;">
                                <lucide-icon name="info" style="margin-right: 6px;" />
                                {{ $t('No_Batches_Available') || 'No available batches for this product in the selected warehouse' }}
                              </div>

                              <div v-else-if="!detail.batches || detail.batches.length === 0" style="padding: 12px 14px; text-align: center; color: #6b7280; font-size: 12px;">
                                <lucide-icon name="info" style="margin-right: 6px;" />
                                {{ $t('Click_Add_To_Pick_Batch') || 'Click "Add" to pick a batch' }}
                              </div>

                              <table v-else style="width: 100%; border-collapse: collapse; font-size: 12px;">
                                <thead>
                                  <tr style="background: #eef2ff;">
                                    <th style="padding: 7px 10px; text-align: left; color: #3730a3; font-weight: 700; text-transform: uppercase; font-size: 10px; letter-spacing: 0.3px;">{{ $t('Batch_No') }} *</th>
                                    <th style="padding: 7px 10px; text-align: left; color: #3730a3; font-weight: 700; text-transform: uppercase; font-size: 10px; letter-spacing: 0.3px;">{{ $t('Expiry_Date') }}</th>
                                    <th style="padding: 7px 10px; text-align: right; color: #3730a3; font-weight: 700; text-transform: uppercase; font-size: 10px; letter-spacing: 0.3px;">{{ $t('Available') || 'Available' }}</th>
                                    <th style="padding: 7px 10px; text-align: right; color: #3730a3; font-weight: 700; text-transform: uppercase; font-size: 10px; letter-spacing: 0.3px;">{{ $t('Quantity') }} *</th>
                                    <th style="padding: 7px 10px; width: 40px;"></th>
                                  </tr>
                                </thead>
                                <tbody>
                                  <tr v-for="(b, bIdx) in detail.batches" :key="'b-' + detail.detail_id + '-' + bIdx" :style="{ background: bIdx % 2 === 1 ? '#f8faff' : '#ffffff', borderTop: '1px solid #e0e7ff' }">
                                    <td style="padding: 6px 8px; vertical-align: middle; min-width: 220px;">
                                      <v-select
                                        :value="b.product_batch_id"
                                        :options="detail.available_batches.map(ab => ({
                                          label: ab.batch_no + (ab.expiry_date ? ' · ' + $t('Exp') + ' ' + ab.expiry_date : '') + ' · ' + ab.qty_available,
                                          value: ab.id
                                        }))"
                                        :reduce="opt => opt.value"
                                        :placeholder="$t('Choose_Batch') || 'Choose batch'"
                                        :append-to-body="true"
                                        @input="val => on_batch_select(detail, bIdx, val)"
                                        style="font-size: 12px;"
                                      />
                                    </td>
                                    <td style="padding: 6px 8px; vertical-align: middle;">
                                      <span v-if="b.expiry_date" :style="expiry_pill_style(b.expiry_date)">
                                        {{ b.expiry_date }}
                                      </span>
                                      <span v-else style="color: #9ca3af;">—</span>
                                    </td>
                                    <td style="padding: 6px 8px; vertical-align: middle; text-align: right; font-weight: 600; color: #3730a3;">
                                      {{ formatNumber(Number(b.qty_available) || 0, 2) }}
                                    </td>
                                    <td style="padding: 6px 8px; vertical-align: middle;">
                                      <b-form-input
                                        size="sm"
                                        type="text"
                                        inputmode="decimal"
                                        lang="en"
                                        pattern="[0-9]*[.,]?[0-9]*"
                                        :value="b.qty"
                                        @input="val => on_batch_qty_input(b, val)"
                                        placeholder="0"
                                        :style="{ textAlign: 'right', fontSize: '12px', padding: '5px 8px', height: '30px', borderRadius: '6px', borderColor: (Number(b.qty) > (Number(b.qty_available) || 0)) ? '#fca5a5' : undefined }"
                                      ></b-form-input>
                                    </td>
                                    <td style="padding: 6px 8px; vertical-align: middle; text-align: center;">
                                      <button
                                        type="button"
                                        @click="remove_batch_from_detail(detail, bIdx)"
                                        style="width: 26px; height: 26px; padding: 0; display: inline-flex; align-items: center; justify-content: center; background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; border-radius: 6px; cursor: pointer; font-size: 12px;"
                                      >
                                        <lucide-icon name="x" />
                                      </button>
                                    </td>
                                  </tr>
                                </tbody>
                              </table>

                              <div v-if="detail.available_batches && detail.available_batches.length && batch_qty_mismatch(detail)" style="padding: 8px 14px; background: #fef3c7; color: #92400e; font-size: 12px; font-weight: 600; border-top: 1px solid #fde68a; display: flex; align-items: center;">
                                <lucide-icon name="info" style="margin-right: 6px;" />
                                {{ $t('Total_batch_qty_mismatch') || 'Total batch quantity does not match the line quantity' }}
                                ({{ formatNumber(batch_total_qty(detail), 2) }} / {{ formatNumber(Number(detail.quantity) || 0, 2) }})
                              </div>
                            </div>
                          </td>
                        </tr>
                        </template>
                        <tr v-if="details.length" class="font-weight-bold bg-light">
                          <td colspan="4" class="text-right">Total Items</td>
                          <td>{{ totalItems }}</td>
                          <td colspan="5"></td>
                        </tr>
                        <tr v-if="details.length" class="font-weight-bold bg-light">
                          <td colspan="4" class="text-right">Total Item Qty</td>
                          <td>{{ formatNumber(totalQuantity, 2) }}</td>
                          <td colspan="5"></td>
                        </tr>
                      </tbody>
                    </table>
                  </div>
                </b-col>

                <div class="offset-md-8 col-md-4 mt-4">
                  <table class="table table-striped table-sm">
                    <tbody>
                      <tr v-if="!hasManagedTaxConfiguration">
                        <td class="bold">{{$t('OrderTax')}}</td>
                        <td>
                          <span>{{currentUser.currency}} {{sale.TaxNet.toFixed(2)}} ({{formatNumber(sale.tax_rate,2)}} %)</span>
                        </td>
                      </tr>
                      <tr v-for="tax in managedTaxPreview.summary" :key="'summary-' + tax.tax_id + '-' + tax.price_type_code">
                        <td>
                          <span class="font-weight-bold">{{ tax.tax_code }} — {{ tax.tax_name }}</span>
                          <small class="d-block text-muted">
                            <template v-if="tax.calculation_type === 'percentage'">{{ formatNumber(Number(tax.rate), 2) }}%</template>
                            <template v-else>Fixed {{ currentUser.currency }} {{ formatNumber(Number(tax.rate), 2) }}</template>
                            on {{ tax.price_type_name }} · {{ tax.behavior }}
                          </small>
                          <small class="d-block text-muted">Taxable base: {{ currentUser.currency }} {{ formatNumber(Number(tax.taxable_base), 2) }}</small>
                        </td>
                        <td :class="tax.behavior === 'deductive' ? 'text-danger' : 'text-success'">
                          {{ tax.behavior === 'deductive' ? '-' : '' }}{{ currentUser.currency }} {{ formatNumber(Number(tax.tax_amount), 2) }}
                        </td>
                      </tr>
                      <tr v-if="managedTaxLoading">
                        <td colspan="2" class="text-muted"><span class="spinner sm spinner-primary mr-2"></span>Calculating managed taxes…</td>
                      </tr>
                      <tr v-if="getLineDiscountAmount() > 0">
                        <td class="bold">Item Discount</td>
                        <td>{{currentUser.currency}} {{getLineDiscountAmount().toFixed(2)}}</td>
                      </tr>
                      <tr v-if="getTargetDiscountAccrualAmount() > 0">
                        <td>
                          <span class="font-weight-bold text-success">Company Further Discount Accrual</span>
                          <small class="d-block text-muted">Supplier incentive only; not deducted from this sale.</small>
                        </td>
                        <td class="text-success">+ {{currentUser.currency}} {{getTargetDiscountAccrualAmount().toFixed(2)}}</td>
                      </tr>
                      <tr>
                        <td class="bold">Additional Order Discount</td>
                        <td>
                          <!-- If percentage: show percent value AND discount amount; else amount only -->
                          <template v-if="String(sale.discount_Method || '2') === '1'">
                            {{ formatNumber(sale.discount, 2) }}% ({{ currentUser.currency }} {{ getManualDiscountAmount().toFixed(2) }})
                          </template>
                          <template v-else>
                            {{currentUser.currency}} {{getManualDiscountAmount().toFixed(2)}}
                          </template>
                        </td>
                      </tr>
                      <tr v-if="discount_from_points && discount_from_points > 0">
                        <td class="bold">{{$t('Discount_from_Points')}}</td>
                        <td>{{currentUser.currency}} {{discount_from_points.toFixed(2)}}</td>
                      </tr>
                      <tr>
                        <td class="bold">{{$t('Shipping')}}</td>
                        <td>{{currentUser.currency}} {{sale.shipping.toFixed(2)}}</td>
                      </tr>
                      <tr>
                        <td>
                          <span class="font-weight-bold">{{$t('Total')}}</span>
                        </td>
                        <td>
                          <span
                            class="font-weight-bold"
                          >{{currentUser.currency}} {{GrandTotal.toFixed(2)}}</span>
                        </td>
                      </tr>
                      <tr v-if="exchange">
                        <td>
                          <span class="font-weight-bold text-success">
                            Exchange Credit ({{ exchange.sale_return_ref }})
                          </span>
                        </td>
                        <td>
                          <span class="font-weight-bold text-success">
                            - {{ currentUser.currency }} {{ formatNumber(exchange.credit, 2) }}
                          </span>
                        </td>
                      </tr>
                      <tr v-if="selectedClientId" class="customer-grand-total-row">
                        <td>
                          <span class="font-weight-bold">Grand Total</span>
                        </td>
                        <td>
                          <span v-if="selectedClientCreditLoading">
                            <span class="spinner sm spinner-primary mr-1"></span>
                            Loading...
                          </span>
                          <span v-else class="font-weight-bold">
                            {{ currentUser.currency }} {{ formatNumber(customerGrandTotal, 2) }}
                          </span>
                        </td>
                      </tr>
                      <tr v-if="exchange && exchangeDifference < 0" class="table-warning">
                        <td>
                          <span class="font-weight-bold text-dark">Remaining Balance to Return</span>
                          <small class="d-block text-muted">Refundable to customer after saving this exchange</small>
                        </td>
                        <td>
                          <span class="font-weight-bold text-danger">
                            {{ currentUser.currency }} {{ formatNumber(Math.abs(exchangeDifference), 2) }}
                          </span>
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>

                <!-- Order Tax  -->
                <b-col lg="3" md="6" sm="12" class="mb-3" v-if="!hasManagedTaxConfiguration && currentUserPermissions && currentUserPermissions.includes('edit_tax_discount_shipping_sale')">
                  <validation-provider
                    name="Order Tax"
                    :rules="{ regex: /^\d*\.?\d*$/}"
                    v-slot="validationContext"
                  >
                    <b-form-group :label="$t('OrderTax')">
                      <b-input-group append="%">
                        <b-form-input
                          :state="getValidationState(validationContext)"
                          aria-describedby="OrderTax-feedback"
                          label="Order Tax"
                          v-model.number="sale.tax_rate"
                          @keyup="keyup_OrderTax()"
                        ></b-form-input>
                      </b-input-group>
                      <b-form-invalid-feedback
                        id="OrderTax-feedback"
                      >{{ validationContext.errors[0] }}</b-form-invalid-feedback>
                    </b-form-group>
                  </validation-provider>
                </b-col>

                <!-- Item discount (already included in each line's net price) -->
                <b-col lg="3" md="6" sm="12" class="mb-3" v-if="currentUserPermissions && currentUserPermissions.includes('edit_tax_discount_shipping_sale')">
                  <b-form-group label="Discount">
                    <b-input-group :append="currentUser.currency">
                      <b-form-input
                        :value="getLineDiscountAmount().toFixed(2)"
                        aria-label="Item discount already applied"
                        readonly
                      ></b-form-input>
                    </b-input-group>
                  </b-form-group>
                </b-col>

                <!-- Additional order discount -->
                <b-col lg="3" md="6" sm="12" class="mb-3" v-if="currentUserPermissions && currentUserPermissions.includes('edit_tax_discount_shipping_sale')">
                  <validation-provider
                    name="Additional Order Discount"
                    :rules="{ regex: /^\d*\.?\d*$/}"
                    v-slot="validationContext"
                  >
                    <b-form-group label="Additional Order Discount">
                      <div class="d-flex" style="gap:8px; align-items:center;">
                        <b-input-group :append="sale.discount_Method === '1' ? '%' : currentUser.currency" class="flex-grow-1">
                          <b-form-input
                            :state="getValidationState(validationContext)"
                            aria-describedby="Discount-feedback"
                            label="Discount"
                            v-model.number="sale.discount"
                            @keyup="keyup_Discount()"
                          ></b-form-input>
                        </b-input-group>
                        <b-form-select
                          v-model="sale.discount_Method"
                          :options="[
                            { text: 'Fixed', value: '2' },
                            { text: 'Percent %', value: '1' }
                          ]"
                          style="max-width: 110px;"
                        ></b-form-select>
                      </div>
                      <b-form-invalid-feedback
                        id="Discount-feedback"
                      >{{ validationContext.errors[0] }}</b-form-invalid-feedback>
                    </b-form-group>
                  </validation-provider>
                </b-col>

                <b-col lg="3" md="6" sm="12" class="mb-3" v-if="sale.transaction_type === 'sale' && clientIsEligible && currentUserPermissions && currentUserPermissions.includes('edit_tax_discount_shipping_sale')">
                  <label>Points to convert</label>
                  <div class="field mb-2">
                    <b-form-input
                      ref="pointsInput"
                      v-model.number="points_to_convert"
                      @input="onPointsToConvertInput"
                      type="text"
                      min="1"
                      :max="selectedClientPoints"
                      step="1"
                      :disabled="selectedClientPoints === 0 || pointsConverted"
                      placeholder="e.g., 200"
                    ></b-form-input>
                    <div class="hint mt-1">Total available: <strong>{{ selectedClientPoints }}</strong> pts</div>
                  </div>

                  <div class="actions d-flex align-items-center" style="gap:10px;">
                    <b-button
                      :variant="pointsConverted ? 'secondary' : 'dark'"
                      @click="convertPointsToDiscount"
                      :disabled="(!pointsConverted && (selectedClientPoints === 0 || !pointsInputValid))"
                    >
                      <template v-if="!pointsConverted">Convert</template>
                      <template v-else>Unconverted</template>
                    </b-button>
                    <small v-if="!pointsConverted && points_to_convert && !pointsInputValid" class="warn">Enter a value from 1 to your available points.</small>
                    <small v-if="!pointsConverted && pointsInputValid" class="ok">Looks good.</small>
                  </div>

                  <div class="result mt-2" v-if="discount_from_points > 0">
                    ✅ Discount of <strong>{{ discount_from_points }}</strong> {{ currentUser.currency }} will be applied
                  </div>

                  <input type="hidden" name="discount_from_points" :value="discount_from_points">
                </b-col>

                <div class="w-100"></div>

                <!-- Shipping  -->
                <b-col lg="3" md="6" sm="12" class="mb-3" v-if="currentUserPermissions && currentUserPermissions.includes('edit_tax_discount_shipping_sale')">
                  <validation-provider
                    name="Shipping"
                    :rules="{ regex: /^\d*\.?\d*$/}"
                    v-slot="validationContext"
                  >
                    <b-form-group :label="$t('Shipping')">
                      <b-input-group :append="currentUser.currency">
                        <b-form-input
                          :state="getValidationState(validationContext)"
                          aria-describedby="Shipping-feedback"
                          label="Shipping"
                          v-model.number="sale.shipping"
                          @keyup="keyup_Shipping()"
                        ></b-form-input>
                      </b-input-group>

                      <b-form-invalid-feedback
                        id="Shipping-feedback"
                      >{{ validationContext.errors[0] }}</b-form-invalid-feedback>
                    </b-form-group>
                  </validation-provider>
                </b-col>

                <!-- Status  -->
                <b-col lg="3" md="6" sm="12" class="mb-3">
                  <validation-provider name="Status" :rules="{ required: true}">
                    <b-form-group slot-scope="{ valid, errors }" :label="$t('Status') + ' ' + '*'">
                      <v-select
                        @input="Selected_Status"
                        :class="{'is-invalid': !!errors.length}"
                        :state="errors[0] ? false : (valid ? true : null)"
                        v-model="sale.statut"
                        :disabled="sale.transaction_type === 'order'"
                        :reduce="label => label.value"
                        :placeholder="$t('Choose_Status')"
                        :options="
                                [
                                  {label: 'completed', value: 'completed'},
                                  {label: 'Pending', value: 'pending'},
                                  {label: 'ordered', value: 'ordered'}
                                ]"
                      ></v-select>
                      <b-form-invalid-feedback>{{ errors[0] }}</b-form-invalid-feedback>
                    </b-form-group>
                  </validation-provider>
                </b-col>

                <!-- Payment status / optional order deposit -->
                <b-col lg="3" md="6" sm="12" class="mb-3" v-if="canRecordInitialPayment && !exchangeCoveredByCredit">
                  <validation-provider name="PaymentStatus">
                    <b-form-group :label="sale.transaction_type === 'order' ? 'Advance Payment' : $t('PaymentStatus')">
                      <v-select
                        @input="Selected_PaymentStatus"
                        :disabled="Number(GrandTotal) < 0"
                        :reduce="label => label.value"
                        v-model="payment.status"
                        :placeholder="$t('Choose_Status')"
                        :options="initialPaymentStatusOptions"
                      ></v-select>
                    </b-form-group>
                  </validation-provider>
                </b-col>

                <b-col cols="12" class="mb-3" v-if="requestedCreditAmount > 0">
                  <b-alert show :variant="!sale.apply_credit_policy ? 'secondary' : (creditPolicy.is_active ? 'info' : 'danger')" class="mb-0">
                    <div class="d-flex align-items-center justify-content-between flex-wrap">
                      <div>
                        <div class="d-flex align-items-center flex-wrap mb-1">
                          <strong class="mr-3">Credit Limit Policy</strong>
                          <b-form-checkbox
                            v-model="sale.apply_credit_policy"
                            switch
                            size="lg"
                            class="mb-0"
                          >
                            <span class="small font-weight-bold">
                              {{ sale.apply_credit_policy ? 'ON' : 'OFF' }}
                            </span>
                          </b-form-checkbox>
                        </div>
                        <template v-if="sale.apply_credit_policy">
                          <div v-if="creditPolicy.is_active">
                            Select the credit period to apply to this invoice.
                            Credit due date: <strong>{{ creditDueDatePreview }}</strong>.
                          </div>
                          <div v-else>Credit transactions are currently disabled by policy.</div>
                          <small>The global policy is preselected. Your selection is saved permanently on this invoice.</small>
                        </template>
                        <div v-else>
                          Credit Limit Policy is off for this invoice. Allowed credit days will not be applied and previous unpaid balances will not block this sale.
                        </div>
                      </div>
                      <div v-if="sale.apply_credit_policy" class="mt-2" style="min-width: 220px;">
                        <label class="font-weight-bold mb-1">Allowed Credit Days</label>
                        <b-form-select
                          v-model.number="sale.credit_days"
                          :options="creditDaysOptions"
                          :disabled="!creditPolicy.is_active"
                        />
                      </div>
                    </div>
                  </b-alert>
                </b-col>

                <!-- Exchange Settlement Card (when returned item credit exceeds/covers the new product price) -->
                <b-col cols="12" class="mb-3" v-if="exchange && exchangeCoveredByCredit">
                  <div class="border rounded p-3" style="background: #f8f9fc; border-color: #e2e8f0 !important; color: #1f2937;">
                    <div class="d-flex justify-content-between align-items-center flex-wrap mb-3 pb-2 border-bottom">
                      <div>
                        <strong class="text-dark">Exchange Balance Settlement</strong>
                        <div class="small text-muted">
                          Replacement product is covered by return {{ exchange.sale_return_ref }} credit.
                        </div>
                      </div>
                      <span class="badge badge-success px-2 py-1">Sale Covered by Exchange Credit</span>
                    </div>

                    <b-row class="mb-3">
                      <b-col lg="4" md="4" sm="12" class="mb-2">
                        <b-form-group label="Current Product Price" class="mb-0">
                          <b-form-input :value="formatNumber(GrandTotal, 2)" readonly />
                        </b-form-group>
                      </b-col>
                      <b-col lg="4" md="4" sm="12" class="mb-2">
                        <b-form-group label="Exchange Credit Available" class="mb-0">
                          <b-form-input :value="formatNumber(exchange.credit, 2)" readonly />
                        </b-form-group>
                      </b-col>
                      <b-col lg="4" md="4" sm="12" class="mb-2">
                        <b-form-group label="Remaining Balance to Customer" class="mb-0">
                          <b-form-input
                            :value="formatNumber(exchangeRemainingToReturn, 2)"
                            class="font-weight-bold text-danger"
                            readonly
                          />
                        </b-form-group>
                      </b-col>
                    </b-row>

                    <template v-if="exchangeRemainingToReturn > 0.009">
                      <b-form-group label="What would you like to do with the remaining balance?" class="mb-3">
                        <b-form-radio-group
                          v-model="exchangeSettlement.mode"
                          :options="[
                            { text: 'Return Remaining Balance to Customer Now (Refund)', value: 'refund' },
                            { text: 'Add Remaining Balance to Customer Credit Balance', value: 'credit_balance' }
                          ]"
                          stacked
                        />
                      </b-form-group>

                      <b-row v-if="exchangeSettlement.mode === 'refund'">
                        <b-col lg="4" md="6" sm="12" class="mb-2">
                          <validation-provider
                            name="Refund Amount"
                            :rules="{ required: true, min_value: 0.01, max_value: exchangeRemainingToReturn }"
                            v-slot="validationContext"
                          >
                            <b-form-group label="Refund Amount *" class="mb-0">
                              <b-form-input
                                type="number"
                                min="0.01"
                                :max="exchangeRemainingToReturn"
                                step="0.01"
                                v-model.number="exchangeSettlement.refund_amount"
                                :state="getValidationState(validationContext)"
                              />
                              <b-form-invalid-feedback>{{ validationContext.errors[0] }}</b-form-invalid-feedback>
                              <small v-if="exchangeCreditLeftAfterRefund > 0.009" class="text-muted">
                                Remaining {{ currentUser.currency }} {{ formatNumber(exchangeCreditLeftAfterRefund, 2) }} will stay in customer credit balance.
                              </small>
                            </b-form-group>
                          </validation-provider>
                        </b-col>

                        <b-col lg="4" md="6" sm="12" class="mb-2">
                          <validation-provider name="Refund Payment Method" :rules="{ required: true }">
                            <b-form-group slot-scope="{ valid, errors }" label="Refund Payment Method *" class="mb-0">
                              <v-select
                                :class="{ 'is-invalid': !!errors.length }"
                                :state="errors[0] ? false : (valid ? true : null)"
                                :reduce="m => m.value"
                                v-model="exchangeSettlement.payment_method_id"
                                :placeholder="$t('PleaseSelect')"
                                :options="availableInitialPaymentMethods.map(m => ({ label: m.name, value: m.id }))"
                              />
                              <b-form-invalid-feedback>{{ errors[0] }}</b-form-invalid-feedback>
                            </b-form-group>
                          </validation-provider>
                        </b-col>

                        <b-col lg="4" md="6" sm="12" class="mb-2" v-if="exchangeRefundAccountType">
                          <validation-provider name="Refund Account" :rules="{ required: true }">
                            <b-form-group slot-scope="{ valid, errors }" :label="exchangeRefundAccountLabel + ' *'" class="mb-0">
                              <v-select
                                :class="{ 'is-invalid': !!errors.length }"
                                :state="errors[0] ? false : (valid ? true : null)"
                                :reduce="a => a.value"
                                v-model="exchangeSettlement.account_id"
                                :placeholder="$t('Choose_Account')"
                                :options="exchangeRefundAccountOptions"
                              />
                              <b-form-invalid-feedback>{{ errors[0] }}</b-form-invalid-feedback>
                            </b-form-group>
                          </validation-provider>
                        </b-col>
                      </b-row>

                      <div v-else class="alert alert-info mb-0 py-2 px-3 small">
                        <strong>{{ currentUser.currency }} {{ formatNumber(exchangeRemainingToReturn, 2) }}</strong>
                        will be kept in the customer's credit balance (Return Due) and can be adjusted against future sales or refunded later.
                      </div>
                    </template>
                  </div>
                </b-col>

                <div class="w-100"></div>

                <!-- Payment choice -->
                <b-col lg="3" md="6" sm="12" class="mb-3" v-if="showInitialPaymentFields">
                  <validation-provider name="Payment choice" :rules="{ required: true}">
                    <b-form-group slot-scope="{ valid, errors }" :label="$t('Paymentchoice') + ' ' + '*'">
                      <v-select
                        :class="{'is-invalid': !!errors.length}"
                        :state="errors[0] ? false : (valid ? true : null)"
                        :reduce="label => label.value"
                        v-model="payment.payment_method_id"
                        @input="Selected_PaymentMethod"
                        :placeholder="$t('PleaseSelect')"
                        :options="availableInitialPaymentMethods.map(method => ({label: method.name, value: method.id}))"

                      ></v-select>
                      <b-form-invalid-feedback>{{ errors[0] }}</b-form-invalid-feedback>
                    </b-form-group>
                  </validation-provider>
                </b-col>


                <!-- Combined customer balance payable -->
                <b-col lg="3" md="6" sm="12" class="mb-3" v-if="showInitialPaymentFields">
                  <b-form-group label="Grand Total Payable *">
                    <b-form-input
                      :value="customerGrandTotal.toFixed(2)"
                      label="Grand Total Payable"
                      aria-label="Grand Total Payable"
                      readonly
                    ></b-form-input>
                  </b-form-group>
                </b-col>


                <!-- Payment Amount -->
                <b-col lg="3" md="6" sm="12" class="mb-3" v-if="showInitialPaymentFields">
                  <validation-provider
                    name="Payment Amount"
                    :rules="{ required: true, min_value: 0.01, regex: /^\d*\.?\d*$/ }"
                    v-slot="validationContext"
                  >
                    <b-form-group label="Payment Amount *">
                      <b-form-input
                        type="number"
                        min="0.01"
                        step="0.01"
                        label="Amount"
                        :placeholder="sale.transaction_type === 'order' ? 'Advance Amount' : 'Payment Amount'"
                        v-model.number="payment.amount"
                        @keyup="Verified_paidAmount(payment.amount)"
                        :state="getValidationState(validationContext)"
                        aria-describedby="Amount-feedback"
                      ></b-form-input>
                      <small v-if="selectedClientPreviousBalance > 0" class="text-muted d-block mt-1">
                        Payment is allocated to the opening balance first, then previous invoices, then this sale.
                      </small>
                      <b-form-invalid-feedback
                        id="Amount-feedback"
                      >{{ validationContext.errors[0] }}</b-form-invalid-feedback>
                    </b-form-group>
                  </validation-provider>
                </b-col>

                <!-- Remaining combined customer balance -->
                <b-col lg="3" md="6" sm="12" class="mb-3" v-if="showInitialPaymentFields">
                  <b-form-group label="Remaining Balance">
                    <b-form-input
                      :value="getPaymentBalance().toFixed(2)"
                      aria-label="Remaining Balance"
                      readonly
                    ></b-form-input>
                  </b-form-group>
                </b-col>

                <div class="w-100"></div>

               
                   <!-- Bank and Easypaisa payments use accounts of the matching type. -->
                  <b-col lg="3" md="6" sm="12" class="mb-3" v-if="showInitialPaymentFields && paymentAccountType">
                    <validation-provider :name="paymentAccountLabel" :rules="{ required: true }">
                      <b-form-group slot-scope="{ valid, errors }" :label="paymentAccountLabel + ' *'">
                        <v-select
                          :class="{'is-invalid': !!errors.length}"
                          :state="errors[0] ? false : (valid ? true : null)"
                          v-model="payment.account_id"
                          :reduce="label => label.value"
                          :placeholder="'Choose ' + paymentAccountLabel"
                          :options="paymentAccountOptions"
                        />
                        <b-form-invalid-feedback>{{ errors[0] }}</b-form-invalid-feedback>
                      </b-form-group>
                    </validation-provider>
                  </b-col>

                <b-col md="12" class="mt-3">
                  <b-form-group :label="$t('Note')">
                    <textarea
                      v-model="sale.notes"
                      rows="4"
                      class="form-control"
                      :placeholder="$t('Afewwords')"
                    ></textarea>
                  </b-form-group>
                </b-col>

                <b-col md="12" v-if="sale.statut === 'completed' && hasBatchValidationErrors">
                  <div style="padding: 10px 14px; background: #fef3c7; color: #92400e; border: 1px solid #fde68a; border-radius: 10px; font-size: 13px; font-weight: 600; display: flex; align-items: center; margin-bottom: 14px;">
                    <lucide-icon name="info" style="margin-right: 8px; font-size: 16px;" />
                    {{ firstBatchErrorMessage }}
                  </div>
                </b-col>

                <b-col md="12">
                  <b-form-group>
                    <b-button type="submit" variant="primary" :disabled="paymentProcessing || managedTaxLoading || hasMinPriceViolation || (sale.statut === 'completed' && hasBatchValidationErrors)">
                      <span v-if="paymentProcessing" class="spinner sm spinner-white mr-2"></span>
                      <lucide-icon v-else class="me-2 font-weight-bold" name="printer" />
                      {{ paymentProcessing ? ($t('Saving') || 'Saving...') : 'Submit and Print' }}
                    </b-button>
                    <div v-once class="typo__p" v-if="paymentProcessing">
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

    <!-- Quick Add/Edit Customer Modal -->
    <validation-observer ref="Quick_Add_Customer_Form">
      <b-modal hide-footer size="lg" id="Quick_Add_Customer" :title="customerModalTitle">
        <b-form @submit.prevent="Submit_Quick_Customer" class="quick-add-customer-form">
          <b-row>
            <!-- Customer Name -->
            <b-col md="6" sm="12">
              <validation-provider
                name="Name Customer"
                :rules="{ required: true}"
                v-slot="validationContext"
              >
                <b-form-group :label="$t('CustomerName') + ' ' + '*'">
                  <b-form-input
                    :state="getValidationState(validationContext)"
                    aria-describedby="name-feedback"
                    label="name"
                    :placeholder="$t('CustomerName')"
                    v-model="client.name"
                  ></b-form-input>
                  <b-form-invalid-feedback id="name-feedback">{{ validationContext.errors[0] }}</b-form-invalid-feedback>
                </b-form-group>
              </validation-provider>
            </b-col>

            <!-- Customer Email -->
            <b-col md="6" sm="12">
              <b-form-group :label="$t('Email')">
                <b-form-input
                  label="email"
                  v-model="client.email"
                  :placeholder="$t('Email')"
                ></b-form-input>
              </b-form-group>
            </b-col>

            <!-- Customer Phone -->
            <b-col md="6" sm="12">
              <b-form-group :label="$t('Phone')">
                <b-form-input
                  label="Phone"
                  v-model="client.phone"
                  :placeholder="$t('Phone')"
                ></b-form-input>
              </b-form-group>
            </b-col>

            <!-- Customer Country -->
            <b-col md="6" sm="12">
              <b-form-group :label="$t('Country')">
                <b-form-input
                  label="Country"
                  v-model="client.country"
                  :placeholder="$t('Country')"
                ></b-form-input>
              </b-form-group>
            </b-col>

            <!-- Customer City -->
            <b-col md="6" sm="12">
              <b-form-group :label="$t('City')">
                <b-form-input
                  label="City"
                  v-model="client.city"
                  :placeholder="$t('City')"
                ></b-form-input>
              </b-form-group>
            </b-col>

            <!-- Customer Tax Number -->
            <b-col md="6" sm="12">
              <b-form-group :label="$t('Tax_Number')">
                <b-form-input
                  label="Tax Number"
                  v-model="client.tax_number"
                  :placeholder="$t('Tax_Number')"
                ></b-form-input>
              </b-form-group>
            </b-col>

            <!-- Customer Address -->
            <b-col md="12" sm="12">
              <b-form-group :label="$t('Adress')">
                <textarea
                  label="Adress"
                  class="form-control"
                  rows="4"
                  v-model="client.adresse"
                  :placeholder="$t('Adress')"
                ></textarea>
              </b-form-group>
            </b-col>

            <!-- Loyalty eligibility -->
            <b-col md="6" sm="12" class="mt-4 mb-4">
              <div class="psx-form-check">
                <input
                  type="checkbox"
                  v-model="client.is_royalty_eligible"
                  class="psx-checkbox psx-form-check-input"
                  id="is_royalty_eligible_quick"
                >
                <label class="psx-form-check-label" for="is_royalty_eligible_quick">
                  <h5>{{ $t('Is_Royalty_Eligible') }}</h5>
                </label>
              </div>
            </b-col>

            <b-col md="12" class="mt-3">
              <b-button variant="secondary" class="mr-2" @click="$bvModal.hide('Quick_Add_Customer')">{{ $t('Cancel') }}</b-button>
              <b-button variant="primary" type="submit" :disabled="SubmitProcessing">{{$t('submit')}}</b-button>
              <div v-once class="typo__p" v-if="SubmitProcessing">
                <div class="spinner sm spinner-primary mt-3"></div>
              </div>
            </b-col>
          </b-row>
        </b-form>
      </b-modal>
    </validation-observer>

    <!-- Modal Update detail Product -->
    <validation-observer ref="Update_Detail">
      <b-modal hide-footer size="lg" id="form_Update_Detail" :title="detail.name">
        <b-form @submit.prevent="submit_Update_Detail">
          <b-row>
            <!-- Unit Price -->
            <b-col lg="6" md="6" sm="12">
              <validation-provider
                name="Product Price"
                :rules="{ required: true , regex: /^\d*\.?\d*$/}"
                v-slot="validationContext"
              >
                <b-form-group :label="$t('ProductPrice') + ' ' + '*'" id="Price-input">
                  <b-form-input
                    label="Product Price"
                    v-model="detail.Unit_price"
                    :state="getValidationState(validationContext)"
                    aria-describedby="Price-feedback"
                  ></b-form-input>
                  <b-form-invalid-feedback id="Price-feedback">{{ validationContext.errors[0] }}</b-form-invalid-feedback>
                  <small v-if="detailHasMinPriceViolation" class="text-danger">{{ $t('Price_below_min_not_allowed') }}</small>
                </b-form-group>
              </validation-provider>
            </b-col>

            <!-- Price Type -->
            <b-col lg="6" md="6" sm="12">
              <validation-provider name="Price Type">
                <b-form-group :label="$t('Price Type')">
                  <v-select
                    :reduce="opt => opt.value"
                    v-model="detail.price_type"
                    @input="val => onChangeDetailPriceType(val)"
                    :options="[
                      {label: $t('Al-Madina Price'), value: 'retail'},
                      {label: $t('Wholesale Price'), value: 'wholesale'}
                    ]"
                  />
                </b-form-group>
              </validation-provider>
            </b-col>

            <!-- Managed tax currently applicable to this sale line -->
            <b-col lg="6" md="6" sm="12">
              <b-form-group label="Managed Tax">
                <b-form-input :value="modalGstTax ? modalGstTax.tax_code + ' — ' + modalGstTax.tax_name : 'No GST configured for this price type'" readonly />
                <small v-if="modalGstTax" class="text-muted">{{ modalGstTax.price_type_name }} · {{ modalGstTax.behavior }}</small>
              </b-form-group>
            </b-col>

            <!-- Managed GST rate -->
            <b-col lg="6" md="6" sm="12">
              <b-form-group label="GST Rate">
                <b-input-group :append="modalGstTax && modalGstTax.calculation_type === 'percentage' ? '%' : currentUser.currency">
                  <b-form-input :value="modalGstTax ? Number(modalGstTax.rate) : 0" readonly />
                </b-input-group>
              </b-form-group>
            </b-col>

            <!-- Per-line GST selection -->
            <b-col lg="6" md="6" sm="12">
              <b-form-group label="GST Applicability *">
                <b-form-select
                  v-model="detail.gst_option"
                  :options="gstApplicabilityOptions"
                  :disabled="modalManagedTaxLoading || !canOverrideManagedTaxes"
                />
                <small v-if="!canOverrideManagedTaxes" class="text-muted">Your role cannot override the automatically applied GST.</small>
                <small v-else class="text-muted">Choose whether GST applies to this sale item.</small>
              </b-form-group>
            </b-col>

            <!-- Discount Method -->
             <b-col lg="6" md="6" sm="12">
              <validation-provider name="Discount Method" :rules="{ required: true}">
                <b-form-group slot-scope="{ valid, errors }" :label="$t('Discount_Method') + ' ' + '*'">
                  <v-select
                    v-model="detail.discount_Method"
                    :reduce="label => label.value"
                    :placeholder="$t('Choose_Method')"
                    :class="{'is-invalid': !!errors.length}"
                    :state="errors[0] ? false : (valid ? true : null)"
                    :options="
                           [
                            {label: 'Percent %', value: '1'},
                            {label: 'Fixed', value: '2'}
                           ]"
                  ></v-select>
                  <b-form-invalid-feedback>{{ errors[0] }}</b-form-invalid-feedback>
                </b-form-group>
              </validation-provider>
            </b-col>

            <!-- Discount Rate -->
           <b-col lg="6" md="6" sm="12">
              <validation-provider
                name="Discount Rate"
                :rules="{ required: true , regex: /^\d*\.?\d*$/}"
                v-slot="validationContext"
              >
                <b-form-group :label="$t('Discount') + ' ' + '*'">
                  <b-form-input
                    label="Discount"
                    v-model.number="detail.discount"
                    :state="getValidationState(validationContext)"
                    aria-describedby="Discount-feedback"
                  ></b-form-input>
                  <b-form-invalid-feedback id="Discount-feedback">{{ validationContext.errors[0] }}</b-form-invalid-feedback>
                </b-form-group>
              </validation-provider>
            </b-col>

            <!-- Unit Sale -->
            <b-col lg="6" md="6" sm="12" v-if="detail.product_type != 'is_service'">
              <validation-provider name="Unit Sale" :rules="{ required: true}">
                <b-form-group slot-scope="{ valid, errors }" :label="$t('UnitSale') + ' ' + '*'">
                  <v-select
                    :class="{'is-invalid': !!errors.length}"
                    :state="errors[0] ? false : (valid ? true : null)"
                    v-model="detail.sale_unit_id"
                    :placeholder="$t('Choose_Unit_Sale')"
                    :reduce="label => label.value"
                    :options="units.map(units => ({label: units.name, value: units.id}))"
                  />
                  <b-form-invalid-feedback>{{ errors[0] }}</b-form-invalid-feedback>
                </b-form-group>
              </validation-provider>
            </b-col>

             <!-- Imei or serial numbers -->
              <b-col lg="12" md="12" sm="12" v-show="detail.is_imei">
                <b-form-group :label="$t('Add_product_IMEI_Serial_number')">
                  <b-form-input
                    label="Add_product_IMEI_Serial_number"
                    v-model="detail.imei_number"
                    :placeholder="$t('Add_product_IMEI_Serial_number')"
                  ></b-form-input>
                </b-form-group>
            </b-col>

            <b-col md="12">
              <b-form-group>
                <b-button
                  variant="primary"
                  type="submit"
                  :disabled="Submit_Processing_detail || detailHasMinPriceViolation"
                ><lucide-icon class="me-2 font-weight-bold" name="check" /> {{$t('submit')}}</b-button>
                <div v-once class="typo__p" v-if="Submit_Processing_detail">
                  <div class="spinner sm spinner-primary mt-3"></div>
                </div>
              </b-form-group>
            </b-col>
          </b-row>
        </b-form>
      </b-modal>
    </validation-observer>

    <CustomerInfoSidebar
      sidebar-id="create-sale-customer-info-sidebar"
      :visible.sync="customerSidebarVisible"
      :loading="selectedClientCreditLoading"
      :info="selectedClientInfo"
      :currency="currentUser && currentUser.currency ? currentUser.currency : ''"
    />
  </div>
</template>


<script>
import { mapActions, mapGetters } from "vuex";
import NProgress from "nprogress";
import CustomerInfoSidebar from "./components/CustomerInfoSidebar.vue";

export default {
  components: {
    CustomerInfoSidebar
  },
  metaInfo: {
    title: "Create Sale"
  },
  data() {
    return {
      focused: false,
      timer:null,
      search_input:'',
      productsLoading: false,
      product_filter:[],

      paymentProcessing: false,
      salePrintWindow: null,
      Submit_Processing_detail:false,
      SubmitProcessing: false,
      isLoading: true,
      warehouses: [],
      clients: [],
      selectedClientId: "",
      customerSidebarVisible: false,
      selectedClientInfo: null,
      customersLoading: false,
      customersSearchTimer: null,
      customerModalMode: "create",
      accounts: [],
      client: {},
      products: [],
      details: [],
      managedTaxLoading: false,
      managedTaxPreviewLoaded: false,
      managedTaxPreviewTimer: null,
      managedTaxRequestSequence: 0,
      targetDiscountRefreshTimer: null,
      managedTaxPreview: {
        rows: [],
        summary: [],
        line_totals: {},
        available_taxes: {},
        managed_available: false,
        totals: null,
      },
      modalManagedTaxes: [],
      modalManagedTaxLoading: false,
      detail: {
        detail_id: "",
        sale_unit_id: "",
        product_type: "",
        name: "",
        Unit_price: "",
        fix_price: "",
        fix_stock: "",
        stock: "",
        tax_method: "",
        discount_Method: "",
        discount: "",
        quantity: "",
        tax_percent: "",
        is_imei: "",
        imei_number: "",
        // modal price type and baselines for correct toggling
        price_type: 'retail',
        retail_unit_price: "",
        wholesale_unit_price: "",
        min_price: 0,
        gst_option: 'gst'
      },
      sales: [],
      exchange: null,
      exchangeSettlement: {
        mode: "refund",
        refund_amount: 0,
        payment_method_id: 2,
        account_id: "",
      },
      payment_methods:[],
      payment: {
        status: "pending",
        payment_method_id: 2,
        amount: "",
        received_amount: "",
        account_id: "",
      },
      selectedClientPoints: 0,
      initialClientPoints: 0,
      showPointsSection: false,
      points_to_convert: 0,
      discount_from_points: 0,
      used_points: 0,
      clientIsEligible: false,
      pointsConverted: false,
      point_to_amount_rate: 0,
      sale: {
        id: "",
        date: new Date().toISOString().slice(0, 10),
        statut: "ordered",
        notes: "",
        client_id: "",
        warehouse_id: "",
        sales_agent_id: null,
        transaction_type: "order",
        credit_days: 30,
        apply_credit_policy: true,
        tax_rate: 0,
        TaxNet: 0,
        shipping: 0,
        discount: 0,
        discount_Method: "2", // "1" for percentage, "2" for fixed (default)
      },
      sales_agents: [],
      // Credit control
      selectedClientCreditLimit: 0,
      selectedClientNetBalance: 0,
      selectedClientPreviousBalance: 0,
      selectedClientOpeningBalance: 0,
      selectedClientInvoiceBalance: 0,
      selectedClientOutstandingSales: [],
      selectedClientCreditLoading: false,
      creditLimitEditorOpen: false,
      creditLimitAmount: "",
      creditLimitSaving: false,
      creditLimitError: "",
      creditPolicy: { allowed_credit_days: 30, is_active: true },
      timer:null,
      total: 0,
      GrandTotal: 0,
      units:[],
      product: {
        id: "",
        product_type: "",
        code: "",
        stock: "",
        quantity: 1,
        discount: "",
        DiscountNet: "",
        discount_Method: "",
        name: "",
        sale_unit_id:"",
        fix_stock:"",
        fix_price:"",
        unitSale: "",
        Net_price: "",
        Unit_price: "",
        Unit_price_wholesale: "",
        // immutable baselines used when toggling price types
        retail_unit_price: "",
        wholesale_unit_price: "",
        wholesale_Net_price: "",
        min_price: 0,
        price_type: 'retail',
        Total_price: "",
        subtotal: "",
        product_id: "",
        detail_id: "",
        taxe: "",
        tax_percent: "",
        tax_method: "",
        gst_option: 'gst',
        product_variant_id: "",
        is_imei: "",
        imei_number:"",
        is_batch_tracked: false,
        batches: [],
        available_batches: [],
        batches_loading: false,
        target_discounts: [],
      }
    };
  },

  computed: {
    ...mapGetters(["currentUserPermissions","currentUser"]),

    exchangeDifference() {
      if (!this.exchange) return 0;
      return Number((Number(this.GrandTotal || 0) - Number(this.exchange.credit || 0)).toFixed(2));
    },

    exchangeRemainingToReturn() {
      if (!this.exchange) return 0;
      return Number(Math.max(0, Number(this.exchange.credit || 0) - Number(this.GrandTotal || 0)).toFixed(2));
    },

    exchangeCoveredByCredit() {
      return !!this.exchange && Number(this.customerGrandTotal || 0) <= 0.009;
    },

    exchangeCreditLeftAfterRefund() {
      if (this.exchangeSettlement.mode !== "refund") {
        return this.exchangeRemainingToReturn;
      }
      return Number(Math.max(0, this.exchangeRemainingToReturn - Number(this.exchangeSettlement.refund_amount || 0)).toFixed(2));
    },

    selectedExchangeRefundMethod() {
      return this.payment_methods.find(m => String(m.id) === String(this.exchangeSettlement.payment_method_id)) || null;
    },

    exchangeRefundAccountType() {
      const name = this.selectedExchangeRefundMethod ? String(this.selectedExchangeRefundMethod.name || "").toLowerCase() : "";
      if (name.includes("easypaisa") || name.includes("easy paisa")) return "easypaisa";
      if (this.selectedExchangeRefundMethod && (Number(this.selectedExchangeRefundMethod.id) === 6 || name.includes("bank"))) return "bank";
      return null;
    },

    exchangeRefundAccountLabel() {
      return this.exchangeRefundAccountType === "easypaisa" ? "Easypaisa Account / Number" : "Bank Account";
    },

    exchangeRefundAccountOptions() {
      return this.accounts
        .filter(account => (account.account_type || "bank") === this.exchangeRefundAccountType)
        .map(account => ({
          label: `${account.account_name}${account.account_num ? ` (${account.account_num})` : ""}`,
          value: account.id,
        }));
    },

    totalItems() {
      return (this.details || []).filter(detail => detail && detail.del !== 1).length;
    },

    totalQuantity() {
      return (this.details || []).reduce((total, detail) => {
        if (!detail || detail.del === 1) return total;
        const quantity = Number(detail.quantity);
        return total + (Number.isFinite(quantity) ? quantity : 0);
      }, 0);
    },

    hasManagedTaxes() {
      return Array.isArray(this.managedTaxPreview.summary) && this.managedTaxPreview.summary.length > 0;
    },

    hasManagedTaxConfiguration() {
      return !!this.managedTaxPreview.managed_available;
    },

    canOverrideManagedTaxes() {
      return (this.currentUserPermissions || []).includes('taxes.override');
    },

    modalGstTax() {
      return (this.modalManagedTaxes || []).find(tax => String(tax.code || tax.tax_code).toUpperCase() === 'GST') || null;
    },

    gstApplicabilityOptions() {
      const options = [];
      if (this.modalGstTax) options.push({ value: 'gst', text: 'GST' });
      options.push({ value: 'no_gst', text: 'No GST' });
      return options;
    },

    customerGrandTotal() {
      const exchangeCredit = this.exchange
        ? Math.min(Number(this.exchange.return_value || 0), Number(this.exchange.credit || 0))
        : 0;
      return Math.max(0, Number(this.GrandTotal || 0) + Number(this.selectedClientPreviousBalance || 0) - exchangeCredit);
    },

    paymentAppliedToPreviousSales() {
      if (this.payment.status === 'pending') return 0;
      return Math.min(
        Number(this.payment.amount || 0),
        Number(this.selectedClientPreviousBalance || 0)
      );
    },

    paymentAppliedToCurrentSale() {
      if (this.payment.status === 'pending') return 0;
      return Math.min(
        Number(this.GrandTotal || 0),
        Math.max(0, Number(this.payment.amount || 0) - this.paymentAppliedToPreviousSales)
      );
    },

    paymentAppliedToExchangeOriginalSale() {
      if (!this.exchange || this.payment.status === 'pending') return 0;

      let remaining = Math.max(
        0,
        Number(this.payment.amount || 0) - Number(this.selectedClientOpeningBalance || 0)
      );
      for (const invoice of this.selectedClientOutstandingSales || []) {
        const due = Number(invoice.outstanding_amount || 0);
        if (Number(invoice.id) === Number(this.exchange.original_sale_id)) {
          return Math.min(remaining, due);
        }
        remaining = Math.max(0, remaining - due);
        if (remaining <= 0.009) break;
      }

      return 0;
    },

    requestedCreditAmount() {
      if (this.sale.transaction_type !== 'sale' || this.sale.statut !== 'completed') return 0;
      const exchangeCredit = this.exchange
        ? Math.min(
            Number(this.exchange.return_value || 0),
            Number(this.exchange.credit || 0) + this.paymentAppliedToExchangeOriginalSale
          )
        : 0;
      return Math.max(0, Number(this.GrandTotal || 0) - this.paymentAppliedToCurrentSale - exchangeCredit);
    },

    canRecordInitialPayment() {
      return this.sale.statut === 'completed' || this.sale.transaction_type === 'order';
    },

    showInitialPaymentFields() {
      return this.canRecordInitialPayment && !this.exchangeCoveredByCredit && this.payment.status !== 'pending';
    },

    initialPaymentStatusOptions() {
      if (this.sale.transaction_type === 'order') {
        return [
          { label: 'No Advance', value: 'pending' },
          { label: 'Partial Advance', value: 'partial' },
          { label: 'Paid in Full', value: 'paid' },
        ];
      }

      return [
        { label: 'Paid', value: 'paid' },
        { label: 'partial', value: 'partial' },
        { label: 'Pending', value: 'pending' },
      ];
    },

    availableInitialPaymentMethods() {
      if (this.sale.transaction_type !== 'order') return this.payment_methods;

      return this.payment_methods.filter(method => {
        const name = String(method.name || '').trim().toLowerCase();
        return Number(method.id) === 2
          || Number(method.id) === 6
          || name === 'cash'
          || name.includes('bank')
          || name.includes('easypaisa')
          || name.includes('easy paisa');
      });
    },

    selectedPaymentMethod() {
      return this.payment_methods.find(method => String(method.id) === String(this.payment.payment_method_id)) || null;
    },

    paymentAccountType() {
      const name = this.selectedPaymentMethod ? String(this.selectedPaymentMethod.name || '').toLowerCase() : '';
      if (name.includes('easypaisa') || name.includes('easy paisa')) return 'easypaisa';
      if (this.selectedPaymentMethod && (Number(this.selectedPaymentMethod.id) === 6 || name.includes('bank'))) return 'bank';
      return null;
    },

    paymentAccountLabel() {
      return this.paymentAccountType === 'easypaisa' ? 'Easypaisa Account / Number' : 'Bank Account';
    },

    paymentAccountOptions() {
      return this.accounts
        .filter(account => (account.account_type || 'bank') === this.paymentAccountType)
        .map(account => ({
          label: `${account.account_name}${account.account_num ? ` (${account.account_num})` : ''}`,
          value: account.id,
        }));
    },

    creditDueDatePreview() {
      const date = new Date(`${this.sale.date || new Date().toISOString().slice(0, 10)}T12:00:00`);
      date.setDate(date.getDate() + Number(this.sale.credit_days || this.creditPolicy.allowed_credit_days || 30));
      return date.toISOString().slice(0, 10);
    },

    creditDaysOptions() {
      const values = Array.isArray(this.creditPolicy.allowed_values)
        ? this.creditPolicy.allowed_values
        : [5, 10, 15, 20, 25, 30];
      return values.map(value => ({ value: Number(value), text: `${value} days` }));
    },

    selectedClientHasZeroCreditLimit() {
      return !!this.selectedClientId
        && !this.selectedClientCreditLoading
        && Number(this.selectedClientCreditLimit || 0) <= 0;
    },

    canUpdateCustomerCreditLimit() {
      return Array.isArray(this.currentUserPermissions)
        && this.currentUserPermissions.includes("customer_credit_limit_update");
    },

    canOpenCustomerModal() {
      if (!Array.isArray(this.currentUserPermissions)) return false;

      return this.selectedClientId
        ? this.currentUserPermissions.includes("Customers_edit")
        : this.currentUserPermissions.includes("Customers_add");
    },

    customerModalTitle() {
      return (this.customerModalMode === "edit" || this.selectedClientId)
        ? this.$t("Edit_Customer")
        : this.$t("Quick_Add_Customer");
    },

    customerOptions() {
      return this.uniqueClients(this.clients).map(client => ({
        label: this.customerOptionLabel(client),
        value: client.id
      }));
    },

    pointsInputValid() {
      const max = Number(this.selectedClientPoints) || 0;
      const val = Number(this.points_to_convert);
      return Number.isInteger(val) && val >= 1 && val <= max;
    },

    

    hasMinPriceViolation() {
      return this.details.some(d => (d.min_price || 0) > 0 && d.Net_price < d.min_price);
    },

    hasBatchValidationErrors() {
      if (!Array.isArray(this.details)) return false;
      for (const d of this.details) {
        if (!d || !d.is_batch_tracked) continue;
        const batches = Array.isArray(d.batches) ? d.batches : [];
        if (batches.length === 0) return true;
        for (const b of batches) {
          if (!b.product_batch_id) return true;
          const q = Number(b.qty);
          if (!(q > 0)) return true;
          if (q > (Number(b.qty_available) || 0)) return true;
        }
        if (this.batch_duplicates(d)) return true;
        if (this.batch_qty_mismatch(d)) return true;
      }
      return false;
    },

    firstBatchErrorMessage() {
      if (!Array.isArray(this.details)) return "";
      for (const d of this.details) {
        if (!d || !d.is_batch_tracked) continue;
        const batches = Array.isArray(d.batches) ? d.batches : [];
        const label = d.name || d.code || "";
        if (batches.length === 0) {
          return (this.$t("Select_Batch_Required_For") || "Select a batch for") + " " + label;
        }
        for (const b of batches) {
          if (!b.product_batch_id) {
            return (this.$t("Select_Batch_Required_For") || "Select a batch for") + " " + label;
          }
          const q = Number(b.qty);
          if (!(q > 0)) {
            return (this.$t("Batch_Qty_Required_For") || "Batch quantity must be greater than 0 for") + " " + label;
          }
          if (q > (Number(b.qty_available) || 0)) {
            return (this.$t("Batch_Qty_Exceeds_Available") || "Batch quantity exceeds available stock for") + " " + label;
          }
        }
        if (this.batch_duplicates(d)) {
          return (this.$t("Duplicate_Batch_Selected") || "The same batch is selected twice for") + " " + label;
        }
        if (this.batch_qty_mismatch(d)) {
          return (this.$t("Total_batch_qty_mismatch") || "Total batch quantity does not match the line quantity") + " — " + label;
        }
      }
      return "";
    },

    // Orders may contain unavailable products because inventory is only
    // consumed when the order is later completed as a sale.
    isStockCheckRequired() {
      return this.sale.transaction_type !== 'order';
    },

    // Disable modal submit if the edited detail would violate min price
    detailHasMinPriceViolation() {
      const unit = parseFloat(this.detail.Unit_price) || 0;
      const discount = parseFloat(this.detail.discount) || 0;
      const taxPercent = parseFloat(this.detail.tax_percent) || 0;

      const discountNet = this.detail.discount_Method == "2"
        ? discount
        : parseFloat((unit * discount) / 100);

      let netPrice = 0;
      if (this.detail.tax_method == "1") {
        // Exclusive
        netPrice = parseFloat(unit - discountNet);
      } else {
        // Inclusive
        const taxe = parseFloat((unit - discountNet) * (taxPercent / 100));
        netPrice = parseFloat(unit - taxe - discountNet);
      }

      return (this.detail.min_price || 0) > 0 && netPrice < this.detail.min_price;
    },

  },

  watch: {
    exchangeRemainingToReturn(val) {
      if (this.exchange && Number(val) > 0) {
        this.exchangeSettlement.refund_amount = Number(val);
      } else {
        this.exchangeSettlement.refund_amount = 0;
      }
    },
    exchangeCoveredByCredit(isCovered) {
      if (isCovered) {
        this.payment.status = "pending";
        this.payment.amount = 0;
      }
    },
    GrandTotal(val) {
      if (Number(val) < 0) {
        this.payment.status = 'pending';
      }
    },
    // Recalculate totals whenever discount type changes (fixed / percentage)
    'sale.discount_Method'(newVal, oldVal) {
      // Ensure totals reflect the new interpretation of sale.discount and discount_from_points
      this.CalculTotal();
    },
    'sale.date'() {
      this.scheduleManagedTaxPreview();
      this.scheduleTargetDiscountRefresh();
    },
    'sale.warehouse_id'() {
      this.scheduleManagedTaxPreview();
      this.scheduleTargetDiscountRefresh();
    }
  },
 

  methods: {

    managedTaxesForLine(detail) {
      if (!detail || !Array.isArray(this.managedTaxPreview.rows)) return [];
      return this.managedTaxPreview.rows.filter(row => String(row.line_key) === String(detail.detail_id));
    },

    availableManagedTaxesForLine(detail) {
      if (!detail || !this.managedTaxPreview.available_taxes) return [];
      return this.managedTaxPreview.available_taxes[String(detail.detail_id)] || [];
    },

    gstOptionsForLine(detail) {
      const hasGst = this.availableManagedTaxesForLine(detail).some(tax => String(tax.tax_code || tax.code).toUpperCase() === 'GST');
      const options = [];
      if (hasGst) options.push({ value: 'gst', text: 'GST' });
      options.push({ value: 'no_gst', text: 'No GST' });
      return options;
    },

    onRowGstOptionChange(detail) {
      if (!detail) return;
      this.$set(detail, 'gst_option', detail.gst_option || 'no_gst');
      this.scheduleManagedTaxPreview();
    },

    managedLineTotal(detail) {
      if (this.hasManagedTaxConfiguration && this.managedTaxPreview.line_totals) {
        const total = this.managedTaxPreview.line_totals[String(detail.detail_id)];
        if (total !== undefined && total !== null) return Number(total) || 0;
      }
      return Number(detail && detail.subtotal) || 0;
    },

    scheduleManagedTaxPreview() {
      if (this.managedTaxPreviewTimer) clearTimeout(this.managedTaxPreviewTimer);
      this.managedTaxPreviewTimer = setTimeout(() => this.loadManagedTaxPreview(), 180);
    },

    loadManagedTaxPreview() {
      if (!this.sale.warehouse_id || !Array.isArray(this.details) || this.details.length === 0) {
        this.managedTaxPreview = { rows: [], summary: [], line_totals: {}, available_taxes: {}, managed_available: false, totals: null };
        this.managedTaxPreviewLoaded = true;
        this.managedTaxLoading = false;
        return;
      }

      const requestSequence = ++this.managedTaxRequestSequence;
      this.managedTaxLoading = true;
      const lines = this.details.map(detail => ({
        line_key: detail.detail_id,
        product_id: detail.product_id,
        product_variant_id: detail.product_variant_id || null,
        price_type: detail.price_type === 'wholesale' ? 'wholesale_price' : 'price',
        unit_price: Number(detail.Unit_price) || 0,
        quantity: Number(detail.quantity) || 0,
        discount: Number(detail.discount) || 0,
        discount_method: String(detail.discount_Method || '2'),
        excluded_tax_codes: detail.gst_option === 'no_gst' ? ['GST'] : [],
      }));

      axios.post('taxes/preview', {
        transaction_type: 'sale_invoice',
        warehouse_id: this.sale.warehouse_id,
        date: this.sale.date,
        discount: Number(this.sale.discount) || 0,
        discount_method: String(this.sale.discount_Method || '2'),
        points_discount: Number(this.discount_from_points) || 0,
        shipping: Number(this.sale.shipping) || 0,
        lines,
      }, {
        // This is an optional background calculation. A permission/configuration
        // failure must not navigate away from an in-progress sale.
        meta: { skipForbiddenRedirect: true },
      }).then(({ data }) => {
        if (requestSequence !== this.managedTaxRequestSequence) return;
        this.managedTaxPreview = {
          rows: data.rows || [],
          summary: data.summary || [],
          line_totals: data.line_totals || {},
          available_taxes: data.available_taxes || {},
          managed_available: !!data.managed_available,
          totals: data.totals || null,
        };
        this.managedTaxPreviewLoaded = true;

        if (this.hasManagedTaxConfiguration && data.totals) {
          this.sale.tax_rate = 0;
          this.sale.TaxNet = Number(data.totals.additive) || 0;
          this.GrandTotal = Number(data.totals.grand_total) || 0;
          this.payment.received_amount = this.formatNumber(this.customerGrandTotal, 2);
          if (this.payment.status === 'paid') {
            this.payment.amount = this.formatNumber(this.customerGrandTotal, 2);
          }
        }
      }).catch(() => {
        if (requestSequence !== this.managedTaxRequestSequence) return;
        this.managedTaxPreview = { rows: [], summary: [], line_totals: {}, available_taxes: {}, managed_available: false, totals: null };
        this.managedTaxPreviewLoaded = true;
      }).finally(() => {
        if (requestSequence === this.managedTaxRequestSequence) this.managedTaxLoading = false;
      });
    },

    customerOptionLabel(client) {
      if (!client) return '';
      const display = String(client.phone || '').trim();
      return display ? client.name + ' - ' + display : client.name;
    },

    normalizedPhone(phone) {
      return String(phone || '').replace(/\D+/g, '');
    },

    uniqueClients(clients) {
      const seen = {};
      return (clients || []).filter(client => {
        if (!client || !client.id) return false;
        const phone = this.normalizedPhone(client.phone);
        const key = phone ? 'phone:' + phone : 'id:' + client.id;

        if (seen[key]) return false;
        seen[key] = true;
        return true;
      });
    },

    setClients(clients) {
      const currentClient = this.clients.find(c => String(c.id) === String(this.selectedClientId));
      const merged = currentClient ? [currentClient].concat(clients || []) : (clients || []);
      this.clients = this.uniqueClients(merged);
    },

    upsertClient(client) {
      if (!client || !client.id) return;
      const otherClients = (this.clients || []).filter(
        existingClient => String(existingClient.id) !== String(client.id)
      );
      this.clients = this.uniqueClients([client].concat(otherClients));
    },

    SearchCustomers(search, loading) {
      if (this.customersSearchTimer) {
        clearTimeout(this.customersSearchTimer);
      }

      if (loading) loading(true);
      this.customersLoading = true;

      this.customersSearchTimer = setTimeout(() => {
        axios
          .get("clients/search", {
            params: {
              q: search || "",
              limit: 20
            }
          })
          .then(response => {
            this.setClients(response.data.clients || []);
          })
          .finally(() => {
            this.customersLoading = false;
            if (loading) loading(false);
          });
      }, 250);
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

    async Selected_customer(selectedClientId) {
      this.closeCreditLimitEditor();
      this.selectedClientCreditLimit = 0;
      this.selectedClientNetBalance = 0;
      this.selectedClientPreviousBalance = 0;
      this.selectedClientOpeningBalance = 0;
      this.selectedClientInvoiceBalance = 0;
      this.selectedClientOutstandingSales = [];
      this.selectedClientInfo = null;
      this.customerSidebarVisible = !!selectedClientId;
      this.selectedClientCreditLoading = !!selectedClientId;
      this.payment.payment_method_id = 2;
      this.savedPaymentMethods= [];
      this.selectedClientPoints = 0;
      this.initialClientPoints = 0;
      this.points_to_convert = 0;
      this.discount_from_points = 0;
      this.used_points = 0;
      this.clientIsEligible = false;
      this.pointsConverted = false; // 👈 Reset conversion state
      this.sale.discount = 0;       // 👈 Reset applied discount
      this.sale.discount_Method = '2'; // Reset to fixed (default)

      const client = this.clients.find(c => String(c.id) === String(selectedClientId));
      if (client) {
        this.client_name = client.name;
        this.selectedClientId = client.id;

        // Fetch customer points
        try {
          const response = await axios.get(`/get_points_client/${selectedClientId}`);
          const data = response.data;

          if (String(this.selectedClientId) !== String(selectedClientId)) return;

          if (data.is_royalty_eligible) {
            this.selectedClientPoints = data.points;
            this.initialClientPoints = data.points;
            this.clientIsEligible = true;
          } else {
            this.selectedClientPoints = 0;
            this.initialClientPoints = 0;
            this.clientIsEligible = false;
          }
        } catch (error) {
          console.error('Error fetching client points:', error);
        }

        if (String(this.selectedClientId) !== String(selectedClientId)) return;

        // Fetch the credit limit, previous balance, and outstanding sale references.
        try {
          const balanceResponse = await axios.get(`/clients/${selectedClientId}/sale-balance`);
          const balanceData = balanceResponse.data;
          if (String(this.selectedClientId) === String(selectedClientId)) {
            this.selectedClientCreditLimit = parseFloat(balanceData.credit_limit || 0);
            this.selectedClientNetBalance = parseFloat(balanceData.credit_balance || 0);
            this.selectedClientPreviousBalance = parseFloat(balanceData.previous_balance || 0);
            this.selectedClientOpeningBalance = parseFloat(balanceData.opening_balance || 0);
            this.selectedClientInvoiceBalance = parseFloat(balanceData.invoice_balance || 0);
            this.selectedClientOutstandingSales = Array.isArray(balanceData.invoices) ? balanceData.invoices : [];
            this.selectedClientInfo = balanceData;
            this.payment.received_amount = this.formatNumber(this.customerGrandTotal, 2);
            if (this.payment.status === 'paid') {
              this.payment.amount = this.formatNumber(this.customerGrandTotal, 2);
            }
          }
        } catch (error) {
          console.error('Error fetching client sale balance:', error);
          if (String(this.selectedClientId) === String(selectedClientId)) {
            this.selectedClientCreditLimit = 0;
            this.selectedClientNetBalance = 0;
            this.selectedClientPreviousBalance = 0;
            this.selectedClientOpeningBalance = 0;
            this.selectedClientInvoiceBalance = 0;
            this.selectedClientOutstandingSales = [];
            this.selectedClientInfo = null;
          }
        } finally {
          if (String(this.selectedClientId) === String(selectedClientId)) {
            this.selectedClientCreditLoading = false;
          }
        }

      } else {
        this.selectedClientId = "";
        this.selectedClientCreditLimit = 0;
        this.selectedClientNetBalance = 0;
        this.selectedClientPreviousBalance = 0;
        this.selectedClientOpeningBalance = 0;
        this.selectedClientInvoiceBalance = 0;
        this.selectedClientOutstandingSales = [];
        this.selectedClientCreditLoading = false;
      }

      // ✅ Recalculate totals after client change
      this.CalculTotal();
    },

    openCreditLimitEditor() {
      if (!this.canUpdateCustomerCreditLimit) return;

      const requestedCredit = Number(this.requestedCreditAmount || 0);
      const suggestedLimit = Math.max(
        Number(this.selectedClientNetBalance || 0) + requestedCredit,
        requestedCredit,
        0
      );

      this.creditLimitAmount = suggestedLimit > 0 ? suggestedLimit.toFixed(2) : "";
      this.creditLimitError = "";
      this.creditLimitEditorOpen = true;
    },

    closeCreditLimitEditor() {
      this.creditLimitEditorOpen = false;
      this.creditLimitAmount = "";
      this.creditLimitError = "";
    },

    saveInitialCreditLimit() {
      const customerId = this.selectedClientId;
      const amount = Number(this.creditLimitAmount);

      if (!this.canUpdateCustomerCreditLimit || !customerId) return;
      if (!Number.isFinite(amount) || amount <= 0) {
        this.creditLimitError = "Enter a credit limit greater than zero.";
        return;
      }

      this.creditLimitSaving = true;
      this.creditLimitError = "";
      axios.post(`/customers/${customerId}/initial-credit-limit`, { credit_limit: amount })
        .then(response => {
          if (String(this.selectedClientId) === String(customerId)) {
            this.selectedClientCreditLimit = Number(response.data.credit_limit || amount);
          }
          this.makeToast("success", response.data.message, this.$t("Success"));
          this.closeCreditLimitEditor();
        })
        .catch(error => {
          this.creditLimitError = this.saleCreationErrorMessage(error);
        })
        .finally(() => {
          this.creditLimitSaving = false;
        });
    },


    convertPointsToDiscount() {
      if (this.pointsConverted) {
        // Reset conversion - sale.discount remains unchanged (it only contains manual discount)
        this.discount_from_points = 0;
        this.used_points = 0;
        this.points_to_convert = 0;
        this.pointsConverted = false;
        // restore available points display
        if (Number.isFinite(this.initialClientPoints)) {
          this.selectedClientPoints = Number(this.initialClientPoints) || 0;
        }
      } else {
        const maxPoints = Number(this.selectedClientPoints) || 0;
        let pts = Number(this.points_to_convert);
        if (!Number.isFinite(pts) || pts <= 0) {
          this.makeToast && this.makeToast('warning', this.$t ? this.$t('Please_enter_points_to_convert') : 'Please enter points to convert', this.$t ? this.$t('Warning') : 'Warning');
          return;
        }
        if (pts > maxPoints) {
          this.makeToast && this.makeToast('warning', this.$t ? this.$t('Entered_points_exceed_available') : 'Entered points exceed available', this.$t ? this.$t('Warning') : 'Warning');
          this.points_to_convert = maxPoints;
          pts = maxPoints;
          this.$nextTick && this.$nextTick(() => {
            const r = this.$refs && this.$refs.pointsInput;
            if (r && r.$el) { try { r.$el.value = String(this.points_to_convert); } catch(e) {} }
          });
        }
        const discount = parseFloat((pts * this.point_to_amount_rate).toFixed(2));
        this.discount_from_points = discount;
        // Don't merge points into sale.discount - keep them separate so input shows only manual discount
        // Points discount is stored in discount_from_points and applied separately in calculations
        this.used_points = pts;
        // ensure input reflects final used points
        this.points_to_convert = pts;
        this.$nextTick && this.$nextTick(() => {
          const r = this.$refs && this.$refs.pointsInput;
          if (r && r.$el) { try { r.$el.value = String(this.points_to_convert); } catch(e) {} }
        });
        this.pointsConverted = true;
        // reduce available points display until saved
        const baseAvail = Number(this.initialClientPoints || this.selectedClientPoints) || 0;
        this.selectedClientPoints = Math.max(0, baseAvail - pts);
      }

      this.CalculTotal(); // Recalculate grand total
    },

    onPointsToConvertInput() {
      let max = Number(this.selectedClientPoints) || 0;
      let val = Number(this.points_to_convert);
      if (!Number.isFinite(val)) val = 0;
      if (val < 0) val = 0;
      val = Math.floor(val);
      if (val > max) {
        // warn and clamp
        this.makeToast && this.makeToast('warning', this.$t ? this.$t('Entered_points_exceed_available') : 'Entered points exceed available', this.$t ? this.$t('Warning') : 'Warning');
        val = max;
      }
      this.points_to_convert = val;
    },
    


     //---------------------- Event Select Status ------------------------------\\

     Selected_Status(value){
      if (this.sale.transaction_type === 'order') {
        this.sale.statut = 'ordered';
        return;
      }
      if (value != "completed") {
        this.payment.status = 'pending';
      }
    
    },

    //---------------------- Event Select Payment Status ------------------------------\\

    Selected_PaymentStatus(value){
      this.payment.received_amount = this.formatNumber(this.customerGrandTotal, 2);

      if (value == "paid") {
        var payment_amount = this.customerGrandTotal.toFixed(2);
        this.payment.amount = this.formatNumber(payment_amount, 2);
      }else{
        this.payment.amount = 0;
      }
    },

    Selected_PaymentMethod() {
      this.payment.account_id = '';
    },

    //---------- keyup paid Amount

    Verified_paidAmount() {
      if (isNaN(this.payment.amount)) {
        this.payment.amount = 0;
      } else if (this.payment.amount > this.customerGrandTotal) {
        this.makeToast(
          "warning",
          this.$t("Paying_amount_is_greater_than_Grand_Total"),
          this.$t("Warning")
        );
        this.payment.amount = 0;
      }
    },

    // Remaining balance across previous invoices and the new sale.
    getPaymentBalance() {
      const payable = Number(this.customerGrandTotal) || 0;
      const paid = Number(this.payment.amount) || 0;
      return parseFloat(Math.max(payable - paid, 0).toFixed(2));
    },


  
    openSalePrintWindow() {
      this.closeSalePrintWindow();
      this.salePrintWindow = window.open('', '_blank', 'width=900,height=700');
      if (this.salePrintWindow) {
        this.salePrintWindow.document.open();
        this.salePrintWindow.document.write('<!doctype html><html><head><title>Preparing Invoice</title></head><body style="font-family:Arial,sans-serif;padding:30px">Saving sale and preparing invoice...</body></html>');
        this.salePrintWindow.document.close();
      }
    },
    closeSalePrintWindow() {
      if (this.salePrintWindow && !this.salePrintWindow.closed) {
        this.salePrintWindow.close();
      }
      this.salePrintWindow = null;
    },
    printCreatedSale(saleId) {
      const printWindow = this.salePrintWindow;
      this.salePrintWindow = null;
      if (!printWindow || printWindow.closed) {
        this.makeToast('warning', 'Sale saved, but the print window was blocked. Please print it from the Sales list.', this.$t('Warning'));
        return Promise.resolve();
      }

      return axios.get(`sale_print_html/${saleId}`).then(response => {
        let printed = false;
        const triggerPrint = () => {
          if (printed || printWindow.closed) return;
          printed = true;
          try {
            printWindow.focus();
            printWindow.print();
          } catch (error) {
            if (!printWindow.closed) printWindow.close();
          }
        };
        printWindow.onafterprint = () => {
          if (!printWindow.closed) printWindow.close();
        };
        printWindow.document.open();
        printWindow.document.write(response.data);
        printWindow.document.close();
        if (printWindow.document.readyState === 'complete') {
          setTimeout(triggerPrint, 150);
        } else {
          printWindow.onload = () => setTimeout(triggerPrint, 150);
        }
      }).catch(() => {
        if (!printWindow.closed) printWindow.close();
        this.makeToast('warning', 'Sale saved, but the invoice could not be opened for printing.', this.$t('Warning'));
      });
    },

    //--- Submit Validate Create Sale
    Submit_Sale() {
      if (this.paymentProcessing) {
        return;
      }

      // hard block if any line violates min price
      if (this.hasMinPriceViolation) {
        this.makeToast('warning', this.$t('Price_below_min_not_allowed'), this.$t('Warning'));
        return;
      }

      this.openSalePrintWindow();
      this.paymentProcessing = true;
      this.$refs.create_sale.validate().then(success => {
        if (!success) {
          this.closeSalePrintWindow();
          this.paymentProcessing = false;
          this.makeToast(
            "danger",
            this.$t("Please_fill_the_form_correctly"),
            this.$t("Failed")
          );
        } else if (Number(this.GrandTotal) < 0) {
          this.closeSalePrintWindow();
          this.paymentProcessing = false;
          const msg = this.$t ? `${this.$t('pos.Total_Payable')} ${this.$t('cannot_be_negative') || 'cannot be negative'}` : 'Total Payable cannot be negative';
          this.makeToast('warning', msg, this.$t ? this.$t('Warning') : 'Warning');
          return;
        } else if (this.payment.amount > this.customerGrandTotal) {
            this.closeSalePrintWindow();
            this.paymentProcessing = false;
            this.makeToast(
              "warning",
              this.$t("Paying_amount_is_greater_than_Grand_Total"),
              this.$t("Warning")
            );
            this.payment.amount = 0;
          } else {
            // Credit Limit Validation (0 means no limit)
            // Only applies when this sale is adding new credit (paid amount < sale total)
            if (this.sale.transaction_type === 'sale' && this.selectedClientId && this.selectedClientCreditLimit > 0) {
              const newSaleDue = Number(this.requestedCreditAmount || 0);

              if (newSaleDue > 0) {
                const currentDue = Math.max(0,
                  parseFloat(this.selectedClientNetBalance || 0) - this.paymentAppliedToPreviousSales
                );
                const newTotalDue = currentDue + newSaleDue;

                if (newTotalDue > this.selectedClientCreditLimit) {
                  this.closeSalePrintWindow();
                  this.paymentProcessing = false;
                  const exceededAmount = newTotalDue - this.selectedClientCreditLimit;
                  this.makeToast(
                    "danger",
                    this.$t("Credit_Limit_Exceeded") + ": " +
                      this.formatNumber(exceededAmount, 2) + " " +
                      this.$t("exceeds_credit_limit_of") + " " +
                      this.formatNumber(this.selectedClientCreditLimit, 2),
                    this.$t("Warning")
                  );
                  return;
                }
              }
            }

            this.Create_Sale();
          }
      }).catch(() => {
        this.closeSalePrintWindow();
        this.paymentProcessing = false;
      });
    },
    //---Submit Validation Update Detail
    submit_Update_Detail() {
      this.$refs.Update_Detail.validate().then(success => {
        if (!success) {
          return;
        } else {
          // block if current edited detail violates min price
          if (this.detailHasMinPriceViolation) {
            this.makeToast('warning', this.$t('Price_below_min_not_allowed'), this.$t('Warning'));
            return;
          }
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

    // Keep policy and validation failures actionable instead of replacing the
    // server's explanation with the generic "Something went Wrong" message.
    saleCreationErrorMessage(error) {
      // main.js deliberately rejects API failures with response.data, so this
      // method accepts both a normal Axios error and that unwrapped payload.
      const data = error && error.response && error.response.data
        ? error.response.data
        : (error && typeof error === 'object' ? error : {});
      const errors = data.errors || {};
      const firstMessage = key => {
        const value = errors[key];
        return Array.isArray(value) ? value[0] : value;
      };
      const rejectionCode = firstMessage('rejection_code');
      let message = firstMessage('credit');

      if (!message) {
        const validationKeys = Object.keys(errors).filter(key => ![
          'rejection_code',
          'customer_credit_limit',
          'total_outstanding_credit',
          'available_credit',
          'requested_credit_amount',
          'overdue_invoices'
        ].includes(key));
        if (validationKeys.length) message = firstMessage(validationKeys[0]);
      }

      if (!message) {
        message = data.message || this.$t('InvalidData') || 'Unable to create sale.';
      }

      if (rejectionCode === 'CREDIT_LIMIT_EXCEEDED') {
        const money = value => `Rs ${Number(value || 0).toLocaleString(undefined, {
          minimumFractionDigits: 2,
          maximumFractionDigits: 2
        })}`;
        message += ` Limit: ${money(firstMessage('customer_credit_limit'))}.`;
        message += ` Used: ${money(firstMessage('total_outstanding_credit'))}.`;
        message += ` Available: ${money(firstMessage('available_credit'))}.`;
        message += ` Requested: ${money(firstMessage('requested_credit_amount'))}.`;
      }

      if (rejectionCode === 'OVERDUE_CREDIT_INVOICE') {
        try {
          const invoices = JSON.parse(firstMessage('overdue_invoices') || '[]');
          if (invoices.length) {
            const invoice = invoices[0];
            message += ` Invoice: ${invoice.invoice_reference}; due ${invoice.credit_due_date};`;
            message += ` outstanding Rs ${Number(invoice.outstanding_amount || 0).toLocaleString()}.`;
            if (invoices.length > 1) message += ` ${invoices.length - 1} more overdue invoice(s).`;
          }
        } catch (ignored) {
          // The primary rejection message is still useful if invoice metadata
          // cannot be decoded.
        }
      }

      return message;
    },

    //---------------------- get_units ------------------------------\\
    get_units(value) {
      axios
        .get("get_units?id=" + value)
        .then(({ data }) => (this.units = data));
    },

    //------ Show Modal Update Detail Product
    Modal_Updat_Detail(detail) {
      NProgress.start();
      NProgress.set(0.1);
      this.get_units(detail.product_id);
      this.detail.detail_id = detail.detail_id;
      this.detail.sale_unit_id = detail.sale_unit_id;
      this.detail.product_type = detail.product_type;
      this.detail.name = detail.name;
      this.detail.Unit_price = detail.Unit_price;
      this.detail.fix_price = detail.fix_price;
      this.detail.fix_stock = detail.fix_stock;
      this.detail.stock = detail.stock;
      this.detail.tax_method = detail.tax_method;
      this.detail.discount_Method = detail.discount_Method;
      this.detail.discount = detail.discount;
      this.detail.quantity = detail.quantity;
      this.detail.tax_percent = detail.tax_percent;
      this.detail.is_imei = detail.is_imei;
      this.detail.imei_number = detail.imei_number;
      this.detail.min_price = detail.min_price || 0;
      // sync price type and baselines into modal detail
      this.detail.price_type = detail.price_type || 'retail';
      this.detail.retail_unit_price = detail.retail_unit_price !== undefined ? detail.retail_unit_price : detail.Unit_price;
      this.detail.wholesale_unit_price = detail.wholesale_unit_price !== undefined ? detail.wholesale_unit_price : detail.Unit_price_wholesale;
      this.detail.gst_option = detail.gst_option || 'gst';
      this.loadModalManagedTaxes();

       setTimeout(() => {
        NProgress.done();
        this.$bvModal.show("form_Update_Detail");
      }, 1000);
    },


    //------ Submit Update Detail Product

    Update_Detail() {
      NProgress.start();
      NProgress.set(0.1);
      this.Submit_Processing_detail = true;
      for (var i = 0; i < this.details.length; i++) {
        if (this.details[i].detail_id === this.detail.detail_id) {

          // this.convert_unit();
           for(var k=0; k<this.units.length; k++){
              if (this.units[k].id == this.detail.sale_unit_id) {
                if(this.units[k].operator == '/'){
                  this.details[i].stock       = this.detail.fix_stock  * this.units[k].operator_value;
                  this.details[i].unitSale    = this.units[k].ShortName;

                }else{
                  this.details[i].stock       = this.detail.fix_stock  / this.units[k].operator_value;
                  this.details[i].unitSale    = this.units[k].ShortName;
                }
              }
            }

            if (this.isStockCheckRequired && this.details[i].stock < this.details[i].quantity) {
              this.details[i].quantity = this.details[i].stock;
            } else {
              this.details[i].quantity =1;
            }
                      
          // persist selected price type from modal BEFORE adjusting baselines
          this.details[i].price_type = this.detail.price_type || this.details[i].price_type;
          this.details[i].Unit_price = this.detail.Unit_price;
          // update baseline for the selected price type
          if (this.details[i].price_type === 'wholesale') {
            this.details[i].wholesale_unit_price = this.detail.Unit_price;
          } else {
            this.details[i].retail_unit_price = this.detail.Unit_price;
          }
          this.details[i].tax_percent = this.detail.tax_percent;
          this.details[i].tax_method = this.detail.tax_method;
          this.$set(this.details[i], 'gst_option', this.detail.gst_option || 'no_gst');
          this.details[i].discount_Method = this.detail.discount_Method;
          this.details[i].discount = this.detail.discount;
          this.details[i].sale_unit_id = this.detail.sale_unit_id;
          this.details[i].imei_number = this.detail.imei_number;
          this.details[i].product_type = this.detail.product_type;

          if (this.details[i].discount_Method == "2") {
            //Fixed
            this.details[i].DiscountNet = this.details[i].discount;
          } else {
            //Percentage %
            this.details[i].DiscountNet = parseFloat(
              (this.details[i].Unit_price * this.details[i].discount) / 100
            );
          }

          if (this.details[i].tax_method == "1") {
            //Exclusive
            this.details[i].Net_price = parseFloat(
              this.details[i].Unit_price - this.details[i].DiscountNet
            );

            this.details[i].taxe = parseFloat(
              (this.details[i].tax_percent *
                (this.details[i].Unit_price - this.details[i].DiscountNet)) /
                100
            );
          } else {
            //Inclusive
            this.details[i].taxe = parseFloat(
              (this.details[i].Unit_price - this.details[i].DiscountNet) *
                (this.details[i].tax_percent / 100)
            );

            this.details[i].Net_price = parseFloat(
              this.details[i].Unit_price -
                this.details[i].taxe -
                this.details[i].DiscountNet
            );
          }

          // Validate against min price after any manual edit
          if (this.details[i].Net_price < (this.details[i].min_price || 0)) {
            this.makeToast('warning', this.$t('Price_below_min_not_allowed'), this.$t('Warning'));
            // revert to retail baseline
            this.details[i].price_type = 'retail';
            this.applyPriceType(this.details[i]);
          }

          this.$forceUpdate();
        }
      }
      this.CalculTotal();

      setTimeout(() => {
        NProgress.done();
        this.Submit_Processing_detail = false;
        this.$bvModal.hide("form_Update_Detail");
      }, 1000);

    },

    onChangeDetailPriceType(newType){
      if (newType) {
        this.detail.price_type = newType;
      }
      this.applyPriceType(this.detail);
      this.loadModalManagedTaxes();
    },

    loadModalManagedTaxes() {
      if (!this.sale.warehouse_id) {
        this.modalManagedTaxes = [];
        this.detail.gst_option = 'no_gst';
        return;
      }
      this.modalManagedTaxLoading = true;
      const priceType = this.detail.price_type === 'wholesale' ? 'wholesale_price' : 'price';
      axios.get('taxes/applicable', {
        params: {
          transaction_type: 'sale_invoice',
          price_type: priceType,
          warehouse_id: this.sale.warehouse_id,
          date: this.sale.date,
        },
        meta: { skipForbiddenRedirect: true },
      }).then(({ data }) => {
        this.modalManagedTaxes = (data.taxes || []).map(tax => {
          const matchedPrice = (tax.price_types || []).find(price => price.code === priceType);
          return {
            ...tax,
            tax_id: tax.tax_id || tax.id,
            tax_code: tax.tax_code || tax.code,
            tax_name: tax.tax_name || tax.name,
            price_type_name: matchedPrice ? matchedPrice.name : (priceType === 'wholesale_price' ? 'Wholesale Price' : 'Sale Price')
          };
        });
        if (!this.modalGstTax) this.detail.gst_option = 'no_gst';
        else if (!this.detail.gst_option) this.detail.gst_option = 'gst';
      }).catch(() => {
        this.modalManagedTaxes = [];
      }).finally(() => {
        this.modalManagedTaxLoading = false;
      });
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
      if (this.sale.warehouse_id != "" &&  this.sale.warehouse_id != null) {
        if (this.productsLoading) return;
        this.timer = setTimeout(() => {

          let barcode = query;
          let weight = null;
          // Check if the barcode is from a weighing scale (13 digits)
          if (barcode.length === 13 && !isNaN(barcode)) {
            // Find the product by product code
            let product = this.products.find(prod => String(prod.code || '') === barcode);
            if (product) {
              this.SearchProduct(product, weight);
              return;
            }else{

              let productCode = barcode.substring(0, 7); // First 7 digits → Product Code
              let weight = parseFloat(barcode.substring(7, 12)) / 1000; // Convert weight (grams to kg)
              let product = this.products.find(prod => String(prod.code || '') === productCode);
              if (product) {
                product.quantity = weight; // Assign weight to product
                this.SearchProduct(product, weight);
                return;
              }
            }

            this.makeToast("danger", "Invalid product code scanned", this.$t("Error"));
            this.search_input= '';
            this.$refs.product_autocomplete.value = "";
            this.product_filter = [];
            return;
          }

          // Regular product search (for non-weighing scale barcodes)
          const q = query.toLowerCase();
          const exactMatches = this.products.filter(product => {
            const code = String(product.code || '');
            const bcode = String(product.barcode || '');
            return code === query || (bcode && bcode === query);
          });
          if (exactMatches.length === 1) {
            this.SearchProduct(exactMatches[0], weight);
          } else {
            this.product_filter = this.products.filter(product => {
              const name = String(product.name || '').toLowerCase();
              const code = String(product.code || '').toLowerCase();
              const bcode = String(product.barcode || '').toLowerCase();
              const altModel = String(product.alt_model_number || '').toLowerCase();
              return name.includes(q) || code.includes(q) || bcode.includes(q) || altModel.includes(q);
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

    //------------------------- get Result Value Search Product

    getResultValue(result) {
      // Product names are the customer-facing model numbers. Keep the
      // generated internal code out of the picker so staff select by model.
      return result.name || result.code;
    },

    //------------------------- Submit Search Product


    SearchProduct(result, weight = null) {
      this.product = {};
      const isInventorySale = this.isStockCheckRequired && result.product_type !== 'is_service';
      const availableStock = Number(result.qte_sale || 0);

      if (isInventorySale && (availableStock <= 0 || (weight !== null && Number(weight) > availableStock))) {
        this.makeToast("warning", this.$t("LowStock"), this.$t("Warning"));
        this.search_input = '';
        if (this.$refs.product_autocomplete) this.$refs.product_autocomplete.value = "";
        this.product_filter = [];
        return;
      }

      if (
        this.details.length > 0 &&
        this.details.some(detail => detail.code === result.code)
      ) {
        this.makeToast("warning", this.$t("AlreadyAdd"), this.$t("Warning"));
      } else {
          if( result.product_type =='is_service'){
            this.product.quantity = 1;
            this.product.code = result.code;
            this.product.stock = '---';
            this.product.fix_stock = '---';
          }else{

            this.product.code = result.code;
            this.product.stock = result.qte_sale;
            this.product.fix_stock = result.qte;

             // Check if it's a weighing scale product
             if (weight !== null) {
              this.product.quantity = weight; // Assign extracted weight
            } else {
              this.product.quantity = this.sale.transaction_type === 'order' ? 1 : Math.min(1, availableStock);
            }

          }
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

      // Refresh batch availability on existing batch-tracked lines since it is warehouse-specific.
      if (Array.isArray(this.details)) {
        for (const d of this.details) {
          if (d && d.is_batch_tracked) {
            this.$set(d, "batches", []);
            this.fetch_batches_for_detail(d);
          }
        }
      }
    },

    //---------------------- Event Select Transaction Type ------------------------------\\
    Selected_Transaction_Type(value) {
      const transactionType = value === 'order' ? 'order' : 'sale';
      this.sale.transaction_type = transactionType;
      this.search_input = '';
      this.product_filter = [];

      if (transactionType === 'order') {
        this.sale.statut = 'ordered';
        this.payment.status = 'pending';
        this.payment.payment_method_id = 2;
        this.payment.account_id = '';
        this.payment.amount = 0;
        this.payment.received_amount = 0;
        this.selectedClientPoints = Number(this.initialClientPoints) || Number(this.selectedClientPoints) || 0;
        this.points_to_convert = 0;
        this.discount_from_points = 0;
        this.used_points = 0;
        this.pointsConverted = false;
      } else if (this.sale.statut === 'ordered') {
        this.sale.statut = 'completed';
      }

      if (this.sale.warehouse_id) {
        this.Get_Products_By_Warehouse(this.sale.warehouse_id);
      }

      this.CalculTotal();
    },

    // ---------------- Quick Add/Edit Customer (like POS) ---------------- \\
    Open_Customer_Modal() {
      if (this.selectedClientId) {
        this.Quick_Edit_Client();
      } else {
        this.Quick_Add_Client();
      }
    },

    async Quick_Edit_Client() {
      const customerId = this.selectedClientId;
      if (!customerId) {
        this.Quick_Add_Client();
        return;
      }

      NProgress.start();
      NProgress.set(0.1);

      try {
        const response = await axios.get("clients/" + customerId);
        if (String(this.selectedClientId) !== String(customerId)) return;

        const selectedClient = response.data && response.data.client;
        if (!selectedClient) throw new Error("Customer details were not returned");

        this.customerModalMode = "edit";
        this.client = {
          ...selectedClient,
          id: selectedClient.id,
          name: selectedClient.name || "",
          email: selectedClient.email || "",
          phone: selectedClient.phone || "",
          tax_number: selectedClient.tax_number || "",
          country: selectedClient.country || "",
          city: selectedClient.city || "",
          adresse: selectedClient.adresse || "",
          is_royalty_eligible: Number(selectedClient.is_royalty_eligible) === 1
        };
        this.resetCustomerModalValidation();
        this.$bvModal.show("Quick_Add_Customer");
      } catch (error) {
        this.makeToast(
          "danger",
          this.$t("InvalidData"),
          this.$t("Failed")
        );
      } finally {
        NProgress.done();
      }
    },

    resetCustomerModalValidation() {
      this.$nextTick(() => {
        if (this.$refs.Quick_Add_Customer_Form) {
          this.$refs.Quick_Add_Customer_Form.reset();
        }
      });
    },

    Quick_Add_Client() {
      this.customerModalMode = "create";
      this.reset_Form_client();
      this.resetCustomerModalValidation();
      this.$bvModal.show("Quick_Add_Customer");
    },

    reset_Form_client() {
      this.client = {
        id: "",
        name: "",
        email: "",
        phone: "",
        tax_number: "",
        country: "",
        city: "",
        adresse: "",
        is_royalty_eligible: false
      };
    },

    Submit_Quick_Customer() {
      if (this.customerModalMode === "edit") {
        this.Submit_Quick_Edit_Customer();
        return;
      }

      this.Submit_Quick_Add_Customer();
    },

    Submit_Quick_Edit_Customer() {
      NProgress.start();
      NProgress.set(0.1);
      this.SubmitProcessing = true;
      this.$refs.Quick_Add_Customer_Form &&
        this.$refs.Quick_Add_Customer_Form.validate().then(success => {
          if (!success) {
            NProgress.done();
            this.SubmitProcessing = false;
            this.makeToast(
              "danger",
              this.$t("Please_fill_the_form_correctly"),
              this.$t("Failed")
            );
            return;
          }

          const customerId = this.client.id;
          const payload = {
            firstname: this.client.firstname || "",
            lastname: this.client.lastname || "",
            name: this.client.name,
            username: this.client.username || "",
            company_name: this.client.company_name || "",
            email: this.client.email || "",
            phone: this.client.phone || "",
            tax_number: this.client.tax_number || "",
            country: this.client.country || "",
            city: this.client.city || "",
            state: this.client.state || "",
            zip: this.client.zip || "",
            adresse: this.client.adresse || "",
            is_royalty_eligible: this.client.is_royalty_eligible || false
          };

          axios
            .put("clients/" + customerId, payload)
            .then(() => {
              NProgress.done();
              this.SubmitProcessing = false;
              this.upsertClient({
                id: customerId,
                name: payload.name,
                phone: payload.phone
              });
              this.client_name = payload.name;
              this.clientIsEligible = !!payload.is_royalty_eligible;

              if (!this.clientIsEligible) {
                this.selectedClientPoints = 0;
                this.initialClientPoints = 0;
                if (this.pointsConverted) {
                  this.discount_from_points = 0;
                  this.used_points = 0;
                  this.points_to_convert = 0;
                  this.pointsConverted = false;
                  this.CalculTotal();
                }
              } else {
                axios.get(`/get_points_client/${customerId}`).then(response => {
                  if (String(this.selectedClientId) !== String(customerId)) return;
                  const points = Number(response.data.points) || 0;
                  this.initialClientPoints = points;
                  this.selectedClientPoints = this.pointsConverted
                    ? Math.max(0, points - (Number(this.used_points) || 0))
                    : points;
                }).catch(() => {});
              }

              this.makeToast(
                "success",
                this.$t("Successfully_Updated"),
                this.$t("Success")
              );
              this.$bvModal.hide("Quick_Add_Customer");
              this.reset_Form_client();
              this.customerModalMode = "create";
            })
            .catch(error => {
              NProgress.done();
              this.SubmitProcessing = false;
              const validationError = error.response && error.response.data && error.response.data.errors
                ? Object.values(error.response.data.errors)[0]
                : null;
              const message = Array.isArray(validationError) ? validationError[0] : validationError;
              this.makeToast(
                "danger",
                message || this.$t("InvalidData"),
                this.$t("Failed")
              );
            });
        });
    },

    Submit_Quick_Add_Customer() {
      NProgress.start();
      NProgress.set(0.1);
      this.SubmitProcessing = true;
      this.$refs.Quick_Add_Customer_Form &&
        this.$refs.Quick_Add_Customer_Form.validate().then(success => {
          if (!success) {
            NProgress.done();
            this.SubmitProcessing = false;
            this.makeToast(
              "danger",
              this.$t("Please_fill_the_form_correctly"),
              this.$t("Failed")
            );
            return;
          }

          axios
            .post("clients", {
              name: this.client.name,
              email: this.client.email || "",
              phone: this.client.phone || "",
              tax_number: this.client.tax_number || "",
              country: this.client.country || "",
              city: this.client.city || "",
              adresse: this.client.adresse || "",
              is_royalty_eligible: this.client.is_royalty_eligible || false
            })
            .then(({ data }) => {
              NProgress.done();
              this.SubmitProcessing = false;

              const newClient = data;
              if (newClient && newClient.id) {
                this.upsertClient({
                  id: newClient.id,
                  name: newClient.name,
                  phone: newClient.phone || ""
                });
                this.selectedClientId = newClient.id;
                // Reuse existing selection logic (points, credit, etc.)
                this.Selected_customer(newClient.id);
              }

              this.makeToast(
                "success",
                this.$t("Successfully_Created"),
                this.$t("Success")
              );
              this.$bvModal.hide("Quick_Add_Customer");
              this.reset_Form_client();
            })
            .catch(() => {
              NProgress.done();
              this.SubmitProcessing = false;
              this.makeToast(
                "danger",
                this.$t("InvalidData"),
                this.$t("Failed")
              );
            });
        });
    },

     //------------------------------------ Get Products By Warehouse -------------------------\\

    scheduleTargetDiscountRefresh() {
      clearTimeout(this.targetDiscountRefreshTimer);
      this.targetDiscountRefreshTimer = setTimeout(() => this.refreshTargetDiscounts(), 250);
    },

    async refreshTargetDiscounts() {
      const warehouseId = this.sale && this.sale.warehouse_id;
      if (!warehouseId || !Array.isArray(this.details) || !this.details.length) return;
      const date = this.sale.date || new Date().toISOString().slice(0, 10);
      await Promise.all(this.details.map(async detail => {
        if (!detail || !detail.product_id) return;
        const variantId = detail.product_variant_id || 0;
        const path = '/show_product_data/' + detail.product_id + '/' + variantId + '/' + warehouseId;
        try {
          const response = await axios.get(path, {params:{date}});
          this.$set(detail, 'target_discounts', Array.isArray(response.data.target_discounts) ? response.data.target_discounts : []);
        } catch (error) {
          this.$set(detail, 'target_discounts', []);
        }
      }));
    },

    Get_Products_By_Warehouse(id) {
      if (!id) return;
      this.productsLoading = true;
      // Start the progress bar.
      NProgress.start();
      NProgress.set(0.1);
      const isOrder = this.sale.transaction_type === 'order';
      const query = "?stock=" + (isOrder ? 0 : 1)
        + "&include_out_of_stock=" + (isOrder ? 1 : 0)
        + "&is_sale=1&product_service=1&product_combo=1";
      axios
        .get("get_Products_by_warehouse/" + id + query)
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

    //----------------------------------------- Add Product to order list -------------------------\\
    add_product() {
      if (
        this.isStockCheckRequired &&
        this.product.product_type !== 'is_service' &&
        (Number(this.product.stock) <= 0 || Number(this.product.quantity) <= 0 || Number(this.product.quantity) > Number(this.product.stock))
      ) {
        this.makeToast("warning", this.$t("LowStock"), this.$t("Warning"));
        return;
      }

      if (this.details.length > 0) {
        this.Last_Detail_id();
      } else if (this.details.length === 0) {
        this.product.detail_id = 1;
      }

      this.details.push(this.product);
      if(this.product.is_imei){
        this.Modal_Updat_Detail(this.product);
      }
    },

    //----------------------------------------- Batch handling -------------------------\\
    fetch_batches_for_detail(detail) {
      if (!detail) return;
      // Ensure all batch-related fields are reactive on the detail (some are added post-push via
      // direct assignment, which in Vue 2 is non-reactive — $set fixes that).
      if (!("batches_loading" in detail)) this.$set(detail, "batches_loading", false);
      if (!("available_batches" in detail)) this.$set(detail, "available_batches", []);
      if (!Array.isArray(detail.batches)) this.$set(detail, "batches", []);

      if (!detail.is_batch_tracked) {
        this.$set(detail, "batches_loading", false);
        return;
      }
      const wid = this.sale && this.sale.warehouse_id;
      if (!wid || !detail.product_id) {
        // Can't fetch yet — make sure we're not stuck in loading.
        this.$set(detail, "batches_loading", false);
        return;
      }
      const variantSeg = (detail.product_variant_id != null && detail.product_variant_id !== "")
        ? detail.product_variant_id
        : 0;
      this.$set(detail, "batches_loading", true);
      axios
        .get(`batches_for_sale/${detail.product_id}/${wid}/${variantSeg}`, { timeout: 15000 })
        .then(response => {
          const list = (response && response.data && Array.isArray(response.data.batches))
            ? response.data.batches
            : [];
          this.$set(detail, "available_batches", list);
          if (!Array.isArray(detail.batches)) this.$set(detail, "batches", []);
          // Seed a first empty batch row if we have availability and the row is empty.
          if (detail.batches.length === 0 && list.length > 0) {
            this.add_batch_to_detail(detail);
          }
        })
        .catch(() => {
          this.$set(detail, "available_batches", []);
        })
        .then(() => {
          // finally-equivalent: always clear the loading flag, even if unexpected errors slip through.
          this.$set(detail, "batches_loading", false);
        });
    },

    add_batch_to_detail(detail) {
      if (!Array.isArray(detail.batches)) this.$set(detail, "batches", []);
      detail.batches.push({
        product_batch_id: null,
        batch_no: "",
        expiry_date: null,
        qty_available: 0,
        qty: detail.batches.length === 0 ? (Number(detail.quantity) || 0) : 0,
      });
    },

    remove_batch_from_detail(detail, idx) {
      if (!Array.isArray(detail.batches)) return;
      detail.batches.splice(idx, 1);
    },

    on_batch_select(detail, idx, batchId) {
      const list = Array.isArray(detail.available_batches) ? detail.available_batches : [];
      const row = detail.batches[idx];
      if (!row) return;
      const picked = list.find(b => b.id === batchId);
      row.product_batch_id = batchId || null;
      if (picked) {
        row.batch_no = picked.batch_no;
        row.expiry_date = picked.expiry_date;
        row.qty_available = Number(picked.qty_available) || 0;
      } else {
        row.batch_no = "";
        row.expiry_date = null;
        row.qty_available = 0;
      }
    },

    on_batch_qty_input(batchRow, raw) {
      let s = raw == null ? "" : String(raw);
      s = s.replace(",", ".").replace(/[^0-9.]/g, "");
      const firstDot = s.indexOf(".");
      if (firstDot !== -1) {
        s = s.slice(0, firstDot + 1) + s.slice(firstDot + 1).replace(/\./g, "");
      }
      this.$set(batchRow, "qty", s);
    },

    batch_total_qty(detail) {
      if (!detail || !Array.isArray(detail.batches)) return 0;
      return detail.batches.reduce((sum, b) => {
        const n = Number(b.qty);
        return sum + (Number.isFinite(n) ? n : 0);
      }, 0);
    },

    batch_qty_mismatch(detail) {
      if (!detail || !detail.is_batch_tracked) return false;
      const lineQty = Number(detail.quantity) || 0;
      return Math.abs(this.batch_total_qty(detail) - lineQty) > 0.0001;
    },

    batch_over_allocates(detail) {
      if (!detail || !detail.is_batch_tracked) return false;
      if (!Array.isArray(detail.batches)) return false;
      for (const b of detail.batches) {
        const q = Number(b.qty) || 0;
        const avail = Number(b.qty_available) || 0;
        if (q > avail) return true;
      }
      return false;
    },

    expiry_pill_style(dateStr) {
      const base = {
        display: "inline-block",
        padding: "2px 8px",
        fontSize: "11px",
        fontWeight: "600",
        borderRadius: "10px",
      };
      if (!dateStr) return Object.assign(base, { background: "#f3f4f6", color: "#6b7280" });
      const today = new Date();
      today.setHours(0, 0, 0, 0);
      const exp = new Date(dateStr);
      if (isNaN(exp.getTime())) return Object.assign(base, { background: "#f3f4f6", color: "#6b7280" });
      exp.setHours(0, 0, 0, 0);
      const diffDays = Math.round((exp - today) / (1000 * 60 * 60 * 24));
      if (diffDays < 0) return Object.assign(base, { background: "#fee2e2", color: "#991b1b" });
      if (diffDays <= 30) return Object.assign(base, { background: "#fef3c7", color: "#92400e" });
      return Object.assign(base, { background: "#dcfce7", color: "#166534" });
    },

    batch_duplicates(detail) {
      if (!detail || !detail.is_batch_tracked) return false;
      if (!Array.isArray(detail.batches)) return false;
      const seen = {};
      for (const b of detail.batches) {
        if (!b.product_batch_id) continue;
        if (seen[b.product_batch_id]) return true;
        seen[b.product_batch_id] = true;
      }
      return false;
    },

    //-----------------------------------Verified QTY ------------------------------\\
    Verified_Qty(detail, id) {
      for (var i = 0; i < this.details.length; i++) {
        if (this.details[i].detail_id === id) {
          const quantity = Number(detail.quantity);
          const stock = Number(detail.stock);
          if (!Number.isFinite(quantity) || quantity <= 0) {
            this.makeToast("warning", this.$t("AddQuantity"), this.$t("Warning"));
            this.$set(this.details[i], 'quantity', this.isStockCheckRequired ? Math.min(1, Math.max(0, stock)) : 1);
          } else if (this.isStockCheckRequired && (stock <= 0 || quantity > stock)) {
            this.makeToast("warning", this.$t("LowStock"), this.$t("Warning"));
            this.$set(this.details[i], 'quantity', Math.max(0, stock));
          } else {
            this.$set(this.details[i], 'quantity', quantity);
          }
          this.CalculTotal();
          this.$forceUpdate();
          return;
        }
      }
    },

    //-----------------------------------increment QTY ------------------------------\\

    increment(detail, id) {
      for (var i = 0; i < this.details.length; i++) {
        if (this.details[i].detail_id == id) {
          const nextQuantity = (Number(this.details[i].quantity) || 0) + 1;
          if (this.isStockCheckRequired && nextQuantity > Number(detail.stock)) {
            this.makeToast("warning", this.$t("LowStock"), this.$t("Warning"));
          } else {
            this.$set(this.details[i], 'quantity', nextQuantity);
            this.CalculTotal();
            this.$forceUpdate();
          }
          return;
        }
      }
    },

    //-----------------------------------decrement QTY ------------------------------\\

    decrement(detail, id) {
      for (var i = 0; i < this.details.length; i++) {
        if (this.details[i].detail_id == id) {
          const nextQuantity = (Number(this.details[i].quantity) || 1) - 1;
          if (nextQuantity > 0) {
            if (this.isStockCheckRequired && nextQuantity > Number(detail.stock)) {
              this.makeToast(
                "warning",
                this.$t("LowStock"),
                this.$t("Warning")
              );
            } else {
              this.$set(this.details[i], 'quantity', nextQuantity);
              this.CalculTotal();
              this.$forceUpdate();
            }
          }
          return;
        }
      }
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

    //-----------------------------------------Calcul Total ------------------------------\\
    CalculTotal() {
      this.total = 0;
      for (var i = 0; i < this.details.length; i++) {
        var tax = this.details[i].taxe * this.details[i].quantity;
        this.details[i].subtotal = parseFloat(
          this.details[i].quantity * this.details[i].Net_price + tax
        );
        this.total = parseFloat(this.total + this.details[i].subtotal);
      }

      // Calculate discount based on type (backward compatible: default to fixed if not set)
      const discountMethod = String(this.sale.discount_Method || '2');
      const discountValue = Number(this.sale.discount || 0);
      let discountAmount = 0;

      if (discountMethod === '1') {
        // Percentage discount on subtotal
        const percentAmount = parseFloat((this.total * (discountValue / 100)).toFixed(2));
        // Points-based discount is always a fixed amount; apply it in addition, but never exceed remaining subtotal
        const remainingAfterPercent = Math.max(this.total - percentAmount, 0);
        const pointsAmount = parseFloat(
          Math.min(Number(this.discount_from_points || 0), remainingAfterPercent).toFixed(2)
        );
        discountAmount = percentAmount + pointsAmount;
      } else {
        // Fixed discount: apply both manual discount and points discount separately
        const manualDiscount = parseFloat(Math.min(discountValue, this.total).toFixed(2));
        const remainingAfterManual = Math.max(this.total - manualDiscount, 0);
        const pointsDiscount = parseFloat(
          Math.min(Number(this.discount_from_points || 0), remainingAfterManual).toFixed(2)
        );
        discountAmount = manualDiscount + pointsDiscount;
      }

      const total_without_discount = parseFloat(
        (this.total - discountAmount).toFixed(2)
      );
      this.sale.TaxNet = parseFloat(
        (total_without_discount * this.sale.tax_rate) / 100
      );
      this.GrandTotal = parseFloat(
        total_without_discount + this.sale.TaxNet + this.sale.shipping
      );

      var grand_total =  this.GrandTotal.toFixed(2);
      this.GrandTotal = parseFloat(grand_total);
      this.payment.received_amount = this.formatNumber(this.customerGrandTotal, 2);
      if (this.payment.status === 'paid') {
        this.payment.amount = this.formatNumber(this.customerGrandTotal, 2);
      }
      this.scheduleManagedTaxPreview();

    },

    //-----------------------------------Delete Detail Product ------------------------------\\
    delete_Product_Detail(id) {
      for (var i = 0; i < this.details.length; i++) {
        if (id === this.details[i].detail_id) {
          this.details.splice(i, 1);
          this.CalculTotal();
        }
      }
    },

    //-----------------------------------verified Order List ------------------------------\\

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
          const quantity = Number(this.details[i].quantity);
          const stock = Number(this.details[i].stock);
          const invalidQuantity = !Number.isFinite(quantity) || quantity <= 0;
          const overStock = this.isStockCheckRequired && (stock <= 0 || quantity > stock);
          if (
            invalidQuantity ||
            overStock
          ) {
            count += 1;
            if (overStock) {
              this.makeToast("warning", this.$t("LowStock"), this.$t("Warning"));
              return false;
            }
          }
          // enforce min price per line
          if ((this.details[i].min_price || 0) > 0 && this.details[i].Net_price < this.details[i].min_price) {
            this.makeToast('warning', this.$t('Price_below_min_not_allowed'), this.$t('Warning'));
            return false;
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

    //---------- keyup OrderTax
    keyup_OrderTax() {
      if (isNaN(this.sale.tax_rate)) {
        this.sale.tax_rate = 0;
      } else if(this.sale.tax_rate == ''){
         this.sale.tax_rate = 0;
        this.CalculTotal();
      }else {
        this.CalculTotal();
      }
    },

    //---------- keyup Discount

    keyup_Discount() {
      if (isNaN(this.sale.discount)) {
        this.sale.discount = 0;
      } else if(this.sale.discount == ''){
         this.sale.discount = 0;
        this.CalculTotal();
      }else {
        this.CalculTotal();
      }
    },

    // Item-level discounts are already included in each row's Net_price.
    // Keep this amount display-only so it is not deducted again as an order discount.
    targetDiscountCurrentSale(detail, targetDiscount) {
      const quantity = Math.max(Number(detail && detail.quantity) || 0, 0);
      const remaining = Math.max(Number(targetDiscount && targetDiscount.remaining_eligible_quantity) || 0, 0);
      const rate = Math.max(Number(targetDiscount && targetDiscount.rate_per_unit) || 0, 0);
      return parseFloat((Math.min(quantity, remaining) * rate).toFixed(2));
    },

    targetDiscountSaleLabel() {
      return this.sale.statut === 'completed'
        ? 'This sale accrual'
        : 'Potential accrual after completion / shipment';
    },

    getTargetDiscountAccrualAmount() {
      if (!Array.isArray(this.details)) return 0;
      const total = this.details.reduce((sum, detail) => {
        const discounts = Array.isArray(detail.target_discounts) ? detail.target_discounts : [];
        return sum + discounts.reduce(
          (lineTotal, targetDiscount) => lineTotal + this.targetDiscountCurrentSale(detail, targetDiscount),
          0
        );
      }, 0);

      return parseFloat(total.toFixed(2));
    },

    getLineDiscountAmount() {
      if (!Array.isArray(this.details)) return 0;

      const amount = this.details.reduce((total, detail) => {
        const unitDiscount = Number(detail && detail.DiscountNet);
        const quantity = Number(detail && detail.quantity);

        if (!Number.isFinite(unitDiscount) || !Number.isFinite(quantity)) {
          return total;
        }

        return total + Math.max(unitDiscount, 0) * Math.max(quantity, 0);
      }, 0);

      return parseFloat(amount.toFixed(2));
    },

    // Calculate discount amount for current sale (for display in summary card)
    // Calculate manual discount amount only (excluding points) for display
    getManualDiscountAmount() {
      try {
        const discountMethod = String(this.sale.discount_Method || '2'); // Default to fixed for backward compatibility
        const discountValue = Number(this.sale.discount || 0);
        const subtotal = this.total || 0;

        if (discountMethod === '1') {
          // Percentage discount on subtotal (manual discount only, no points)
          return parseFloat((subtotal * (discountValue / 100)).toFixed(2));
        } else {
          // Fixed discount (manual discount only, no points)
          return parseFloat(Math.min(discountValue, subtotal).toFixed(2));
        }
      } catch (e) {
        return Number(this.sale.discount || 0);
      }
    },
    
    // Calculate total discount amount (includes both manual and points) for display
    getCurrentSaleDiscountAmount() {
      try {
        const discountMethod = String(this.sale.discount_Method || '2'); // Default to fixed for backward compatibility
        const discountValue = Number(this.sale.discount || 0);
        const subtotal = this.total || 0;

        if (discountMethod === '1') {
          // Percentage discount on subtotal
          const percentAmount = parseFloat((subtotal * (discountValue / 100)).toFixed(2));
          // Points-based discount is always a fixed amount; add it for display
          const remainingAfterPercent = Math.max(subtotal - percentAmount, 0);
          const pointsAmount = parseFloat(
            Math.min(Number(this.discount_from_points || 0), remainingAfterPercent).toFixed(2)
          );
          return percentAmount + pointsAmount;
        } else {
          // Fixed discount: apply both manual discount and points discount separately
          const manualDiscount = parseFloat(Math.min(discountValue, subtotal).toFixed(2));
          const remainingAfterManual = Math.max(subtotal - manualDiscount, 0);
          const pointsDiscount = parseFloat(
            Math.min(Number(this.discount_from_points || 0), remainingAfterManual).toFixed(2)
          );
          return manualDiscount + pointsDiscount;
        }
      } catch (e) {
        return Number(this.sale.discount || 0);
      }
    },

    //---------- keyup Shipping

    keyup_Shipping() {
      if (isNaN(this.sale.shipping)) {
        this.sale.shipping = 0;
      } else if(this.sale.shipping == ''){
         this.sale.shipping = 0;
        this.CalculTotal();
      }else {
        this.CalculTotal();
      }
    },

    async processPayment() {
      // Legacy helper kept for backward compatibility; Stripe processing removed.
      return this.Create_Sale();
    },
    //--------------------------------- Create Sale -------------------------\\
    Create_Sale() {
      if (this.verifiedForm()) {
        if (Number(this.GrandTotal) < 0) {
          this.closeSalePrintWindow();
          this.paymentProcessing = false;
          const msg = this.$t ? `${this.$t('pos.Total_Payable')} ${this.$t('cannot_be_negative') || 'cannot be negative'}` : 'Total Payable cannot be negative';
          this.makeToast('warning', msg, this.$t ? this.$t('Warning') : 'Warning');
          return;
        }

        // Batch validation for batch-tracked products (only enforced when completed).
        if (this.sale.statut === 'completed' && this.hasBatchValidationErrors) {
          this.closeSalePrintWindow();
          this.paymentProcessing = false;
          this.makeToast('warning', this.firstBatchErrorMessage, this.$t('Warning') || 'Warning');
          return;
        }

        // Start the progress bar.
        NProgress.start();
        NProgress.set(0.1);

        {
          this.paymentProcessing = true;
          const detailsPayload = this.details.map(d => {
            const out = Object.assign({}, d);
            if (this.hasManagedTaxConfiguration) {
              out.subtotal = this.managedLineTotal(d);
              out.tax_ids = Array.from(new Set(this.managedTaxesForLine(d).map(tax => Number(tax.tax_id))));
            }
            // Strip helper UI-only fields and pass clean batches
            delete out.available_batches;
            delete out.batches_loading;
            delete out.supplier_id;
            delete out.supplier_name;
            delete out.supplier_tax_status;
            delete out.target_discounts;
            if (d.is_batch_tracked && Array.isArray(d.batches)) {
              out.batches = d.batches
                .filter(b => b && b.product_batch_id && Number(b.qty) > 0)
                .map(b => ({
                  product_batch_id: Number(b.product_batch_id),
                  qty: Number(b.qty),
                  unit_price: d.Unit_price,
                }));
            } else {
              out.batches = [];
            }
            return out;
          });
          axios
            .post("sales", {
              date: this.sale.date,
              client_id: this.selectedClientId,
              warehouse_id: this.sale.warehouse_id,
              sales_agent_id: this.sale.sales_agent_id || null,
              transaction_type: this.sale.transaction_type,
              credit_days: (this.requestedCreditAmount > 0 && this.sale.apply_credit_policy) ? Number(this.sale.credit_days) : null,
              apply_credit_policy: !!this.sale.apply_credit_policy,
              statut: this.sale.statut,
              notes: this.sale.notes,
              tax_rate: this.sale.tax_rate?this.sale.tax_rate:0,
              TaxNet: this.sale.TaxNet?this.sale.TaxNet:0,
              discount: this.sale.discount?this.sale.discount:0,
              discount_Method: String(this.sale.discount_Method || '2'), // '1' = percent, '2' = fixed
              shipping: this.sale.shipping?this.sale.shipping:0,
              GrandTotal: this.GrandTotal,
              details: detailsPayload,
              payment: this.payment,
              amount: parseFloat((Number(this.payment.amount) || 0).toFixed(2)),
              received_amount: parseFloat(this.GrandTotal).toFixed(2),
              change: this.getPaymentBalance().toFixed(2),
              discount_from_points: this.discount_from_points,
              used_points: this.used_points,
              exchange_id: this.exchange ? this.exchange.id : null,
              exchange_settlement_mode: (this.exchange && this.exchangeRemainingToReturn > 0.009) ? this.exchangeSettlement.mode : null,
              exchange_refund_amount: (this.exchange && this.exchangeRemainingToReturn > 0.009 && this.exchangeSettlement.mode === 'refund')
                ? Number(this.exchangeSettlement.refund_amount || 0)
                : null,
              exchange_refund_payment_method_id: (this.exchange && this.exchangeRemainingToReturn > 0.009 && this.exchangeSettlement.mode === 'refund')
                ? this.exchangeSettlement.payment_method_id
                : null,
              exchange_refund_account_id: (this.exchange && this.exchangeRemainingToReturn > 0.009 && this.exchangeSettlement.mode === 'refund' && this.exchangeRefundAccountType)
                ? this.exchangeSettlement.account_id
                : null,
            })
            .then(response => {
              this.makeToast(
                "success",
                this.$t("Successfully_Created"),
                this.$t("Success")
              );
              NProgress.done();
              this.paymentProcessing = false;
              const saleId = response && response.data ? response.data.sale_id : null;
              if (!saleId) {
                this.closeSalePrintWindow();
                this.makeToast('warning', 'Sale saved, but its invoice ID was not returned for printing.', this.$t('Warning'));
                this.$router.push({ name: "index_sales" });
                return;
              }
              this.printCreatedSale(saleId).finally(() => {
                this.$router.push({ name: "index_sales" });
              });
            })
            .catch(error => {
              this.closeSalePrintWindow();
              NProgress.done();
              this.paymentProcessing = false;
              this.makeToast(
                "danger",
                this.saleCreationErrorMessage(error),
                this.$t("Failed")
              );
            });
        }
      } else {
        this.closeSalePrintWindow();
        this.paymentProcessing = false;
      }
    },

    //-------------------------------- Get Last Detail Id -------------------------\\
    Last_Detail_id() {
      this.product.detail_id = 0;
      var len = this.details.length;
      this.product.detail_id = this.details[len - 1].detail_id + 1;
    },

    //---------------------------------Get Product Details ------------------------\\

    Get_Product_Details(product_id, variant_id) {
      const wid = this.sale && this.sale.warehouse_id ? this.sale.warehouse_id : null;
      const path = wid
        ? '/show_product_data/' + product_id + '/' + variant_id + '/' + wid
        : '/show_product_data/' + product_id + '/' + variant_id;
      const url = path + '?date=' + encodeURIComponent(this.sale.date || new Date().toISOString().slice(0, 10));

      axios.get(url).then(response => {
        this.product.discount           = response.data.discount;
        this.product.DiscountNet        = response.data.DiscountNet;
        this.product.discount_Method    = response.data.discount_method;
        this.product.product_id = response.data.id;
        this.product.product_type = response.data.product_type;
        this.product.name = response.data.name;
        this.product.Net_price = response.data.Net_price;
        this.product.Unit_price = response.data.Unit_price;
        this.product.Unit_price_wholesale = response.data.Unit_price_wholesale;
        // store immutable baselines to allow correct toggling between price types
        this.product.retail_unit_price = response.data.Unit_price;
        this.product.wholesale_unit_price = response.data.Unit_price_wholesale;
        this.product.wholesale_Net_price = response.data.wholesale_Net_price;
        this.product.min_price = response.data.min_price;
        this.product.taxe = response.data.tax_price;
        this.product.tax_method = response.data.tax_method;
        this.product.tax_percent = response.data.tax_percent;
        this.$set(this.product, 'supplier_id', response.data.supplier_id || null);
        this.$set(this.product, 'supplier_name', response.data.supplier_name || null);
        this.$set(this.product, 'supplier_tax_status', response.data.supplier_tax_status || null);
        this.$set(this.product, 'target_discounts', Array.isArray(response.data.target_discounts) ? response.data.target_discounts : []);
        this.$set(
          this.product,
          'gst_option',
          response.data.supplier_tax_status === 'non_gst' ? 'no_gst' : 'gst'
        );
        this.product.unitSale = response.data.unitSale;
        this.product.fix_price = response.data.fix_price;
        this.product.sale_unit_id = response.data.sale_unit_id;
        this.product.is_imei = response.data.is_imei;
        this.product.imei_number = '';
        this.product.warehouse_location = response.data.warehouse_location
          ? (response.data.warehouse_location.name
              ? `${response.data.warehouse_location.code} - ${response.data.warehouse_location.name}`
              : response.data.warehouse_location.code)
          : null;
        this.product.price_type = 'retail';
        this.applyPriceType(this.product);

        // ensure min price respected
        if (this.product.Net_price < (this.product.min_price || 0)) {
          this.product.price_type = 'retail';
          this.applyPriceType(this.product);
        }

        // Reset batch data for this product; will be hydrated after push if batch-tracked.
        // Use $set so Vue 2 tracks these fields reactively even though this.product was
        // reassigned to a bare {} in SearchProduct (direct assignment afterwards is non-reactive).
        this.$set(this.product, "is_batch_tracked", !!response.data.is_batch_tracked);
        this.$set(this.product, "batches", []);
        this.$set(this.product, "available_batches", []);
        this.$set(this.product, "batches_loading", false);

        this.add_product();
        if (response.data && response.data.auto_choki) {
          this.addAutoChoki(response.data.auto_choki, this.product.product_id);
        }
        this.CalculTotal();

        if (this.product.is_batch_tracked) {
          // Fetch available batches for the just-added line (last detail).
          const last = this.details[this.details.length - 1];
          if (last) {
            this.fetch_batches_for_detail(last);
          }
        }
      });
    },

    addAutoChoki(choki, parentProductId) {
      if (!choki || !choki.id) return;
      const chokiCost = Number(choki.choki_cost || 0);

      // Roll the Choki cost price into the Refrigerator's unit price (once per parent line)
      if (chokiCost > 0 && parentProductId) {
        const parentLine = [...this.details]
          .reverse()
          .find(d => !d.is_auto_choki && Number(d.product_id) === Number(parentProductId));
        if (parentLine && !parentLine._chokiCostIncluded) {
          parentLine._chokiCostIncluded = chokiCost;
          parentLine.Unit_price = parseFloat(((Number(parentLine.Unit_price) || 0) + chokiCost).toFixed(2));
          if (parentLine.retail_unit_price !== undefined && parentLine.retail_unit_price !== null) {
            parentLine.retail_unit_price = parseFloat(((Number(parentLine.retail_unit_price) || 0) + chokiCost).toFixed(2));
          }
          if (parentLine.wholesale_unit_price !== undefined && parentLine.wholesale_unit_price !== null) {
            parentLine.wholesale_unit_price = parseFloat(((Number(parentLine.wholesale_unit_price) || 0) + chokiCost).toFixed(2));
          }
          this.applyPriceType(parentLine);
        }
      }

      const existing = this.details.find(
        d => d.is_auto_choki && Number(d.product_id) === Number(choki.id)
      );
      if (existing) {
        existing.quantity = Number(existing.quantity || 0) + 1;
        return;
      }

      const nextDetailId = this.details.length > 0
        ? Math.max(...this.details.map(d => Number(d.detail_id) || 0)) + 1
        : 1;

      this.details.push({
        detail_id: nextDetailId,
        product_id: choki.id,
        product_variant_id: null,
        product_type: choki.product_type || 'is_single',
        code: choki.code,
        name: choki.name,
        Unit_price: 0,
        Net_price: 0,
        Total_price: 0,
        retail_unit_price: 0,
        wholesale_unit_price: 0,
        Unit_price_wholesale: 0,
        wholesale_Net_price: 0,
        min_price: 0,
        regular_unit_price: 0,
        cost_price: chokiCost,
        price_type: 'retail',
        fix_price: 0,
        discount: 0,
        DiscountNet: 0,
        discount_Method: '2',
        taxe: 0,
        tax_percent: 0,
        tax_method: '1',
        gst_option: 'no_gst',
        quantity: 1,
        stock: Number(choki.stock || 0),
        fix_stock: Number(choki.stock || 0),
        unitSale: choki.unitSale || 'Pc',
        sale_unit_id: choki.sale_unit_id || null,
        is_imei: !!choki.is_imei,
        imei_number: '',
        is_batch_tracked: false,
        batches: [],
        available_batches: [],
        batches_loading: false,
        subtotal: 0,
        is_auto_choki: true,
        linked_ref_product_id: parentProductId || null,
      });

      const costText = chokiCost > 0
        ? ` (Rs 0.00 on invoice · cost Rs ${chokiCost.toLocaleString()} added to refrigerator price)`
        : ' (Rs 0.00 on invoice)';
      this.makeToast("info", `Auto-added Ref Stand: ${choki.name}${costText}`, "Ref Stand (Choki)");
    },

    applyPriceType(prod){
      // choose immutable baseline based on selected price type
      const selectedIsWholesale = prod.price_type === 'wholesale';
      const hasWholesaleBaseline = prod.wholesale_unit_price !== undefined && prod.wholesale_unit_price !== null && prod.wholesale_unit_price !== '';
      const hasRetailBaseline = prod.retail_unit_price !== undefined && prod.retail_unit_price !== null && prod.retail_unit_price !== '';

      if (selectedIsWholesale && hasWholesaleBaseline) {
        prod.Unit_price = parseFloat(prod.wholesale_unit_price);
      } else if (hasRetailBaseline) {
        prod.Unit_price = parseFloat(prod.retail_unit_price);
      }

      // Recompute discount/tax derived values based on Unit_price and method
      if (prod.discount_Method == "2") {
        prod.DiscountNet = parseFloat(prod.discount || 0);
      } else {
        prod.DiscountNet = parseFloat(((parseFloat(prod.Unit_price) || 0) * (parseFloat(prod.discount) || 0)) / 100);
      }

      const unitAfterDiscount = (parseFloat(prod.Unit_price) || 0) - (parseFloat(prod.DiscountNet) || 0);
      const taxPercent = parseFloat(prod.tax_percent) || 0;

      if (prod.tax_method == "1") {
        // Exclusive
        prod.Net_price = parseFloat(unitAfterDiscount);
        prod.taxe = parseFloat((taxPercent * unitAfterDiscount) / 100);
      } else {
        // Inclusive
        prod.taxe = parseFloat(unitAfterDiscount * (taxPercent / 100));
        prod.Net_price = parseFloat((parseFloat(prod.Unit_price) || 0) - (parseFloat(prod.taxe) || 0) - (parseFloat(prod.DiscountNet) || 0));
      }
    },

    onChangePriceType(detail, newType){
      if (newType) {
        detail.price_type = newType;
      }
      this.applyPriceType(detail);
      // enforce min price rule on change
      if(detail.Net_price < detail.min_price){
        this.makeToast('warning', this.$t('Price_below_min_not_allowed'), this.$t('Warning'));
        // revert to retail if wholesale violates minimum
        detail.price_type = 'retail';
        this.applyPriceType(detail);
      }
      this.$forceUpdate();
      this.CalculTotal();
    },

    //---------------------------------------Get Elements ------------------------------\\
    GetElements() {
      const exchangeId = this.$route.query.exchange_id;
      axios
        .get("sales/create", { params: exchangeId ? { exchange_id: exchangeId } : {} })
        .then(response => {
          this.setClients(response.data.clients);
          this.warehouses = response.data.warehouses;
          this.sales_agents = response.data.sales_agents || [];
          this.accounts = response.data.accounts;
          this.payment_methods = response.data.payment_methods;
          this.point_to_amount_rate = response.data.point_to_amount_rate;
          this.exchange = response.data.exchange || null;
          if (this.exchange) {
            this.selectedClientId = this.exchange.client_id;
            this.sale.warehouse_id = this.exchange.warehouse_id;
            this.sale.transaction_type = 'sale';
            this.sale.statut = 'completed';
            this.Selected_customer(this.selectedClientId);
            this.Selected_Warehouse(this.sale.warehouse_id);
          }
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
    axios.get("credit-policy/current")
      .then(response => {
        this.creditPolicy = response.data.policy;
        this.$set(this.sale, 'credit_days', Number(this.creditPolicy.allowed_credit_days || 30));
      })
      .catch(() => { /* backend uses the same safe 30-day default */ });
  }
};
</script>

<style>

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

  /* Points section helpers (lightweight, scoped to this page) */
  .hint { font-size: 13px; color: #6b7280; }
  .hint strong { color: #111827; }
  .warn { color: #b45309; font-size: 12px; }
  .ok { color: #065f46; font-size: 12px; }
  .result { font-size: 13px; color: #1e3a8a; background: #eef2ff; border: 1px dashed #c7d2fe; border-radius: 10px; padding: 8px 10px; }

  .customer-grand-total-row td {
    border-top: 2px solid #663399 !important;
    background: #f5f0f8;
  }

  .customer-grand-total-row .font-weight-bold {
    color: #4b2473;
    font-size: 15px;
  }

  .customer-previous-balance {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px 12px;
    padding: 10px 12px;
    border: 1px solid #d8dce6;
    border-radius: 8px;
    background: #f8f9fc;
  }

  .customer-previous-balance-label {
    color: #374151;
    font-weight: 600;
  }

  .customer-previous-balance-amount {
    color: #111827;
    font-size: 16px;
  }

  .customer-balance-breakdown {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px 12px;
    width: 100%;
    color: #4b5563;
    font-size: 13px;
  }

  .customer-balance-breakdown strong {
    color: #111827;
  }

  .customer-balance-references {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px;
    padding-left: 12px;
    border-left: 1px solid #d8dce6;
  }

  .customer-balance-reference {
    color: #663399;
    font-weight: 600;
    text-decoration: underline;
  }

  .customer-balance-reference:hover {
    color: #4b2473;
  }

  .sale-credit-limit-action {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
    padding: 10px 12px;
    border: 1px solid #f6c86b;
    border-radius: 8px;
    background: #fffbeb;
  }

  .sale-credit-limit-controls {
    display: flex;
    align-items: center;
    gap: 8px;
  }

  .sale-credit-limit-controls .input-group {
    width: 240px;
  }

  .table-responsive::after {
    content: '';
    display: block;
    height: 150px; /* gives breathing space for last dropdown */
  }

  /* ===== v-select in input-group =====
     A global rule (specificity 0,4,0) sets
       .input-group:not(.input-group-sm):not(.input-group-lg) .btn { height: 42px }
     which makes the quick-add button 42px and — via align-items: stretch —
     drags the whole input-group to 42px, while the standalone warehouse
     v-select beside it stays at its natural height. Override only the
     button height (with !important to beat that 0,4,0 global selector)
     so the customer select matches the warehouse select. */
  .input-group.category-input-group {
    display: flex;
    align-items: stretch;
    flex-wrap: nowrap;
  }

  .input-group.category-input-group .v-select {
    flex: 1 1 auto;
    min-width: 0;
  }

  .input-group.category-input-group .v-select .vs__dropdown-toggle {
    border-top-right-radius: 0;
    border-bottom-right-radius: 0;
  }

  .input-group.category-input-group .input-group-append {
    align-items: stretch;
  }

  .input-group.category-input-group .category-add-btn {
    border-top-left-radius: 0;
    border-bottom-left-radius: 0;
    white-space: nowrap;
    height: calc(1.5em + 0.7rem + 0px) !important;
  }
</style>
