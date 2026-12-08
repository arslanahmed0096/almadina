<template>
  <div class="main-content">
    <breadcumb :page="isExchange ? 'Exchange Product' : $t('CreateSaleReturn')" :folder="$t('ListReturns')"/>
    <div v-if="isLoading" class="loading_page spinner spinner-primary mr-3"></div>

    <validation-observer ref="create_sale_return" v-if="!isLoading">
      <b-form @submit.prevent="Submit_sale_return">
        <b-row>
          <b-col lg="12" md="12" sm="12">
            <b-card>
              <b-row>
                <b-col v-if="isExchange" md="12">
                  <b-alert show variant="info">
                    <strong>Exchange step 1 of 2:</strong> select the product being returned. No cash refund is issued now; its value will be applied to the replacement sale in step 2.
                  </b-alert>
                </b-col>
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
                        v-model="sale_return.date"
                      ></b-form-input>
                      <b-form-invalid-feedback
                        id="OrderTax-feedback"
                      >{{ validationContext.errors[0] }}</b-form-invalid-feedback>
                    </b-form-group>
                  </validation-provider>
                </b-col>

                  <!-- Sale -->
               <b-col lg="4" md="4" sm="12" class="mb-3">
                  <b-form-group :label="$t('Sale')">
                    <b-form-input
                      label="Sale"
                      v-model="sale_return.sale_ref"
                      disabled="disabled"
                    ></b-form-input>
                  </b-form-group>
                </b-col>

                 <!-- Status  -->
                <b-col lg="4" md="4" sm="12" class="mb-3">
                  <validation-provider name="Status" :rules="{ required: true}">
                    <b-form-group slot-scope="{ valid, errors }" :label="$t('Status') + ' ' + '*'">
                      <v-select
                        :class="{'is-invalid': !!errors.length}"
                        :state="errors[0] ? false : (valid ? true : null)"
                        v-model="sale_return.statut"
                        :disabled="isExchange"
                        :reduce="label => label.value"
                        :placeholder="$t('Choose_Status')"
                        :options="
                                [
                                  {label: 'Received', value: 'received'},
                                  {label: 'Pending', value: 'pending'}
                                ]"
                      ></v-select>
                      <b-form-invalid-feedback>{{ errors[0] }}</b-form-invalid-feedback>
                    </b-form-group>
                  </validation-provider>
                </b-col>
       
                <!-- details product  -->
                <b-col md="12">
                  <h5>{{$t('list_product_returns')}} *</h5>
                  <div class="alert alert-danger">{{$t('products_refunded_alert')}}</div>
                  <div v-if="sale_return.is_partial_shipment_return" class="alert alert-info">
                    This is a partially shipped order. Only delivered items are listed and returnable; unshipped items remain on the order.
                  </div>

                  <div class="table-responsive">
                    <table class="table table-hover">
                      <thead class="bg-gray-300">
                        <tr>
                          <th scope="col">#</th>
                          <th scope="col">{{$t('ProductName')}}</th>
                          <th scope="col">{{$t('Net_Unit_Price')}}</th>
                          <th scope="col">{{$t('Quantity_sold')}}</th>
                          <th scope="col">{{$t('Qty_return')}}</th>
                          <th scope="col">{{$t('Discount')}}</th>
                          <th scope="col">{{$t('Tax')}}</th>
                          <th scope="col">{{$t('SubTotal')}}</th>
                          <!-- <th scope="col" class="text-center">
                            <i class="fa fa-trash"></i>
                          </th> -->
                        </tr>
                      </thead>
                      <tbody>
                        <tr v-if="details.length <=0">
                          <td colspan="9">{{$t('NodataAvailable')}}</td>
                        </tr>
                        <tr v-for="detail  in details">
                          <td>{{detail.detail_id}}</td>
                          <td>
                            <span>{{detail.code}}</span>
                            <br>
                            <span class="badge badge-success">{{detail.name}}</span>
                            <div v-if="detail.is_batch_tracked" class="mt-1">
                              <span
                                class="badge"
                                style="background:#eef2ff; color:#4f46e5; font-weight:600; letter-spacing:0.3px;"
                                :title="$t('Auto_Batch_Mirror_Hint') || 'Original sale batches will be auto-credited proportionally when this return is received.'"
                              >
                                <lucide-icon name="package" style="margin-right:3px;" />{{ $t('Batches') || 'Batches' }} · Auto
                              </span>
                            </div>
                          </td>
                          <td>{{currentUser.currency}} {{formatNumber(detail.Net_price, 3)}}</td>
                          <td>
                            <span
                              class="badge badge-outline-warning"
                            >{{detail.sale_quantity}} {{detail.unitSale}}</span>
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
                                  @keyup="Verified_Qty(detail,detail.detail_id)"
                                  :min="0.00"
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
                          <td>{{currentUser.currency}} {{formatNumber(detail.DiscountNet * detail.quantity, 2)}}</td>
                          <td>{{currentUser.currency}} {{formatNumber(detail.taxe * detail.quantity, 2)}}</td>
                          <td>{{currentUser.currency}} {{detail.subtotal.toFixed(2)}}</td>
                           <!-- <td>
                            <lucide-icon class="text-25 text-danger" name="x" @click="delete_Product_Detail(detail.detail_id)" />
                          </td> -->
                        </tr>
                      </tbody>
                    </table>
                  </div>
                </b-col>

                <div class="offset-md-9 col-md-3 mt-4">
                  <table class="table table-striped table-sm">
                    <tbody>
                      <tr>
                        <td class="bold">{{$t('OrderTax')}}</td>
                        <td>
                          <span>{{currentUser.currency}} {{sale_return.TaxNet.toFixed(2)}} ({{formatNumber(sale_return.tax_rate ,2)}} %)</span>
                        </td>
                      </tr>
                      <tr>
                        <td class="bold">{{$t('Discount')}}</td>
                        <td>{{currentUser.currency}} {{sale_return.discount.toFixed(2)}}</td>
                      </tr>
                      <tr>
                        <td class="bold">{{$t('Shipping')}}</td>
                        <td>{{currentUser.currency}} {{sale_return.shipping.toFixed(2)}}</td>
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
                    </tbody>
                  </table>
                </div>

                <b-col v-if="!isExchange" md="12" class="mb-3">
                  <b-card class="border" title="Refund Amount">
                    <b-alert variant="info" show>
                      Record how the customer is refunded. The combined refund can be partial, but cannot exceed the Sale Return total.
                    </b-alert>
                    <b-row>
                      <b-col lg="4" md="6" sm="12">
                        <b-form-group label="Cash Refund">
                          <b-input-group :append="currentUser.currency">
                            <b-form-input type="number" min="0" step="0.01" v-model.number="sale_return.refund_cash_amount"></b-form-input>
                          </b-input-group>
                        </b-form-group>
                      </b-col>
                      <b-col lg="4" md="6" sm="12">
                        <b-form-group label="Bank Refund">
                          <b-input-group :append="currentUser.currency">
                            <b-form-input type="number" min="0" step="0.01" v-model.number="sale_return.refund_bank_amount"></b-form-input>
                          </b-input-group>
                        </b-form-group>
                        <validation-provider v-if="Number(sale_return.refund_bank_amount) > 0" name="Bank Account" :rules="{ required: true }" v-slot="validationContext">
                          <b-form-group label="Bank Account *">
                            <v-select
                              v-model="sale_return.refund_bank_account_id"
                              :reduce="item => item.value"
                              :options="bankAccountOptions"
                              :class="{'is-invalid': !!validationContext.errors.length}"
                              placeholder="Choose bank account / number"
                            />
                            <b-form-invalid-feedback>{{ validationContext.errors[0] }}</b-form-invalid-feedback>
                          </b-form-group>
                        </validation-provider>
                      </b-col>
                      <b-col lg="4" md="6" sm="12">
                        <b-form-group label="EasyPaisa Refund">
                          <b-input-group :append="currentUser.currency">
                            <b-form-input type="number" min="0" step="0.01" v-model.number="sale_return.refund_easypaisa_amount"></b-form-input>
                          </b-input-group>
                        </b-form-group>
                        <validation-provider v-if="Number(sale_return.refund_easypaisa_amount) > 0" name="Easypaisa Account" :rules="{ required: true }" v-slot="validationContext">
                          <b-form-group label="Easypaisa Account / Number *">
                            <v-select
                              v-model="sale_return.refund_easypaisa_account_id"
                              :reduce="item => item.value"
                              :options="easypaisaAccountOptions"
                              :class="{'is-invalid': !!validationContext.errors.length}"
                              placeholder="Choose Easypaisa number"
                            />
                            <b-form-invalid-feedback>{{ validationContext.errors[0] }}</b-form-invalid-feedback>
                          </b-form-group>
                        </validation-provider>
                      </b-col>
                    </b-row>
                    <div class="text-right">
                      <strong>Total refund: {{currentUser.currency}} {{refundTotal.toFixed(2)}}</strong>
                      <span class="ml-3" :class="refundRemaining < 0 ? 'text-danger' : 'text-muted'">
                        Remaining: {{currentUser.currency}} {{refundRemaining.toFixed(2)}}
                      </span>
                    </div>
                  </b-card>
                </b-col>

                 <!-- Order Tax  -->
                <b-col v-if="!isExchange" lg="4" md="4" sm="12" class="mb-3">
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
                          v-model.number="sale_return.tax_rate"
                          @keyup="keyup_OrderTax()"
                        ></b-form-input>
                      </b-input-group>
                      <b-form-invalid-feedback
                        id="OrderTax-feedback"
                      >{{ validationContext.errors[0] }}</b-form-invalid-feedback>
                    </b-form-group>
                  </validation-provider>
                </b-col>

                <!-- Discount -->
                <b-col v-if="!isExchange" lg="4" md="4" sm="12" class="mb-3">
                  <validation-provider
                    name="Discount"
                    :rules="{ regex: /^\d*\.?\d*$/}"
                    v-slot="validationContext"
                  >
                    <b-form-group :label="$t('Discount')">
                      <b-input-group :append="currentUser.currency">
                        <b-form-input
                          :state="getValidationState(validationContext)"
                          aria-describedby="Discount-feedback"
                          label="Discount"
                          v-model.number="sale_return.discount"
                          @keyup="keyup_Discount()"
                        ></b-form-input>
                      </b-input-group>
                      <b-form-invalid-feedback
                        id="Discount-feedback"
                      >{{ validationContext.errors[0] }}</b-form-invalid-feedback>
                    </b-form-group>
                  </validation-provider>
                </b-col>

                <!-- Shipping  -->
                <b-col v-if="!isExchange" lg="4" md="4" sm="12" class="mb-3">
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
                          v-model.number="sale_return.shipping"
                          @keyup="keyup_Shipping()"
                        ></b-form-input>
                      </b-input-group>
                      <b-form-invalid-feedback
                        id="Shipping-feedback"
                      >{{ validationContext.errors[0] }}</b-form-invalid-feedback>
                    </b-form-group>
                  </validation-provider>
                </b-col>
                
                <b-col md="12">
                  <b-form-group :label="$t('Please_provide_any_details')">
                    <textarea
                      v-model="sale_return.notes"
                      rows="4"
                      class="form-control"
                      :placeholder="$t('Afewwords')"
                    ></textarea>
                  </b-form-group>
                </b-col>
                <b-col md="12">
                  <b-form-group>
                    <b-button variant="primary" @click="Submit_sale_return" :disabled="SubmitProcessing"><lucide-icon class="me-2 font-weight-bold" name="check" /> {{ isExchange ? 'Continue to Replacement Sale' : $t('submit') }}</b-button>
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

  </div>
</template>

<script>
import { mapActions, mapGetters } from "vuex";
import NProgress from "nprogress";

export default {
  metaInfo: {
    title: "Create Sale Return"
  },
  data() {
    return {
      isLoading: true,
      SubmitProcessing:false,
      details: [],
      detail: {},
      sales: [],
      accounts: [],
      sale_return: {
        id: "",
        date: new Date().toISOString().slice(0, 10),
        statut: "received",
        notes: "",
        client_id: "",
        warehouse_id: "",
        sale_id:"",
        tax_rate: 0,
        TaxNet: 0,
        shipping: 0,
        discount: 0,
        refund_cash_amount: 0,
        refund_bank_amount: 0,
        refund_easypaisa_amount: 0,
        refund_cash_account_id: null,
        refund_bank_account_id: null,
        refund_easypaisa_account_id: null
      },
      total: 0,
      GrandTotal: 0,
      discountManuallyEdited: false,
    };
  },

  computed: {
    ...mapGetters(["currentUser"]),
    isExchange() {
      return String(this.$route.query.exchange || '') === '1';
    },
    bankAccountOptions() {
      return this.accountOptionsForType('bank');
    },
    easypaisaAccountOptions() {
      return this.accountOptionsForType('easypaisa');
    },
    refundTotal() {
      return Number(this.sale_return.refund_cash_amount || 0)
        + Number(this.sale_return.refund_bank_amount || 0)
        + Number(this.sale_return.refund_easypaisa_amount || 0);
    },
    refundRemaining() {
      return Number((this.GrandTotal - this.refundTotal).toFixed(2));
    }
  },

  methods: {

    accountOptionsForType(type) {
      return this.accounts
        .filter(account => (account.account_type || 'bank') === type)
        .map(account => ({
          label: `${account.account_name}${account.account_num ? ` (${account.account_num})` : ''}`,
          value: account.id,
        }));
    },


    //--- Submit Validate Create Sale Return
    Submit_sale_return() {
      this.$refs.create_sale_return.validate().then(success => {
        if (!success) {
          this.makeToast(
            "danger",
            this.$t("Please_fill_the_form_correctly"),
            this.$t("Failed")
          );
        } else {
          this.create_sale_return();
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
 
    //---------------------- Event Select sale ------------------------------\\
    // Selected_Sale_Ref(value) {
    //   this.Get_Products_By_Sale(value);
    // },

    //------------------------------------ Get Products By Sale -------------------------\\

    // Get_Products_By_Sale(id) {
    //   // Start the progress bar.
    //     NProgress.start();
    //     NProgress.set(0.1);
    //   axios
    //     .get("get_Products_by_sale/" + id)
    //      .then(response => {
    //         this.details = response.data.details;
    //         this.sale_return = response.data.sale_return;
    //         this.sale_return.date = new Date().toISOString().slice(0, 10);
    //         this.Calcul_Total();
    //         NProgress.done();

    //         })
    //       .catch(error => {
    //       });
    // },

    //-----------------------------------Verified QTY ------------------------------\\
    Verified_Qty(detail, id) {
      for (var i = 0; i < this.details.length; i++) {
        if (this.details[i].detail_id == id) {
          if (isNaN(detail.quantity)) {
            this.details[i].quantity = 1;
          }

          if (detail.quantity > detail.sale_quantity) {
            this.makeToast("warning", this.$t("qty_return_is_greater_than_qty_sold"), this.$t("Warning"));
            this.details[i].quantity = detail.sale_quantity;
          } else {
            this.details[i].quantity = detail.quantity;
          }

          this.Calcul_Total();
          this.$forceUpdate();
        }
      }
    },

    //-----------------------------------increment QTY ------------------------------\\

    increment(detail, id) {
      for (var i = 0; i < this.details.length; i++) {
        if (this.details[i].detail_id == id) {
          if (detail.quantity + 1 > detail.sale_quantity) {
            this.makeToast("warning", this.$t("qty_return_is_greater_than_qty_sold"), this.$t("Warning"));
          } else {
            this.formatNumber(this.details[i].quantity++, 2);
          }
        }
      }
      this.$forceUpdate();
      this.Calcul_Total();
    },

    //-----------------------------------decrement QTY ------------------------------\\

    decrement(detail, id) {
      for (var i = 0; i < this.details.length; i++) {
        if (this.details[i].detail_id == id) {
          if (detail.quantity - 1 > 0) {
            if (detail.quantity - 1 > detail.sale_quantity) {
              this.makeToast(
                "warning",
                this.$t("qty_return_is_greater_than_qty_sold"),
                this.$t("Warning")
              );
            } else {
              this.formatNumber(this.details[i].quantity--, 2);
            }
          }
        }
      }
      this.$forceUpdate();
      this.Calcul_Total();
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
    Calcul_Total() {
      this.total = 0;
      for (var i = 0; i < this.details.length; i++) {
        var tax = this.details[i].taxe * this.details[i].quantity;
        this.details[i].subtotal = parseFloat(
          this.details[i].quantity * this.details[i].Net_price + tax
        );
        this.total = parseFloat(this.total + this.details[i].subtotal);
      }

      if (!this.discountManuallyEdited) {
        const saleOrderDiscount = Number(this.sale_return.sale_order_discount || 0);
        const saleItemsGross = Number(this.sale_return.sale_items_gross || 0);
        if (saleOrderDiscount > 0 && saleItemsGross > 0 && this.total > 0) {
          const ratio = Math.min(1, this.total / saleItemsGross);
          this.sale_return.discount = parseFloat((saleOrderDiscount * ratio).toFixed(2));
        } else {
          this.sale_return.discount = 0;
        }
      }

      const total_without_discount = parseFloat(
        Math.max(0, this.total - Number(this.sale_return.discount || 0))
      );
      this.sale_return.TaxNet = parseFloat(
        (total_without_discount * this.sale_return.tax_rate) / 100
      );
      this.GrandTotal = parseFloat(
        total_without_discount +
          this.sale_return.TaxNet +
          this.sale_return.shipping
      );

      var grand_total =  this.GrandTotal.toFixed(2);
      this.GrandTotal = parseFloat(grand_total);
    },

    //---------- keyup OrderTax
    keyup_OrderTax() {
      if (isNaN(this.sale_return.tax_rate)) {
        this.sale_return.tax_rate = 0;
      } else if(this.sale_return.tax_rate == ''){
         this.sale_return.tax_rate = 0;
        this.Calcul_Total();
      }else {
        this.Calcul_Total();
      }
    },

    //---------- keyup Discount

    keyup_Discount() {
      this.discountManuallyEdited = true;
      if (isNaN(this.sale_return.discount)) {
        this.sale_return.discount = 0;
      } else if(this.sale_return.discount == ''){
         this.sale_return.discount = 0;
        this.Calcul_Total();
      }else {
        this.Calcul_Total();
      }
    },

    //---------- keyup Shipping

    keyup_Shipping() {
      if (isNaN(this.sale_return.shipping)) {
        this.sale_return.shipping = 0;
      } else if(this.sale_return.shipping == ''){
         this.sale_return.shipping = 0;
        this.Calcul_Total();
      }else {
        this.Calcul_Total();
      }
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

    //-----------------------------------verified Qty If Null || 0 ------------------------------\\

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
          if (Number(this.details[i].quantity || 0) > 0) {
            count += 1;
          }
         
        }

        if (count === 0) {
          this.makeToast("warning", this.$t("Please_add_return_quantity"), this.$t("Warning"));

          return false;
        } else {
          return true;
        }
      }
    },

    //--------------------------------- Create Sale Return -------------------------\\
    create_sale_return() {
      if (this.verifiedForm()) {
        if (this.refundTotal > this.GrandTotal + 0.005) {
          this.makeToast("warning", "The combined refund cannot exceed the Sale Return total.", this.$t("Warning"));
          return;
        }
        this.SubmitProcessing = true;
        NProgress.start();
        NProgress.set(0.1);
        axios
          .post("returns/sale", {
            date: this.sale_return.date,
            client_id: this.sale_return.client_id,
            sale_id: this.sale_return.sale_id,
            warehouse_id: this.sale_return.warehouse_id,
            statut: this.sale_return.statut,
            notes: this.sale_return.notes,
            tax_rate: this.sale_return.tax_rate?this.sale_return.tax_rate:0,
            TaxNet: this.sale_return.TaxNet?this.sale_return.TaxNet:0,
            discount: this.sale_return.discount?this.sale_return.discount:0,
            shipping: this.sale_return.shipping?this.sale_return.shipping:0,
            GrandTotal: this.GrandTotal,
            refund_cash_amount: this.sale_return.refund_cash_amount || 0,
            refund_bank_amount: this.sale_return.refund_bank_amount || 0,
            refund_easypaisa_amount: this.sale_return.refund_easypaisa_amount || 0,
            refund_cash_account_id: this.sale_return.refund_cash_account_id || null,
            refund_bank_account_id: this.sale_return.refund_bank_account_id || null,
            refund_easypaisa_account_id: this.sale_return.refund_easypaisa_account_id || null,
            is_exchange: this.isExchange,
            details: this.details
          })
          .then(response => {
            NProgress.done();
            this.makeToast(
              "success",
              this.$t("Successfully_Created"),
              this.$t("Success")
            );

            this.SubmitProcessing = false;
            if (this.isExchange && response.data && response.data.exchange_id) {
              this.$router.push({ name: "store_sale", query: { exchange_id: response.data.exchange_id } });
            } else {
              this.$router.push({ name: "index_sale_return" });
            }
          })
          .catch(error => {
            NProgress.done();
            const data = error && error.response && error.response.data ? error.response.data : {};
            const errors = data.errors || {};
            const firstKey = Object.keys(errors)[0];
            const message = firstKey && Array.isArray(errors[firstKey])
              ? errors[firstKey][0]
              : (data.message || this.$t("InvalidData"));
            this.makeToast("danger", message, this.$t("Failed"));
            this.SubmitProcessing = false;
          });
      }
    },

   

    //--------------------------------------- Get Elements ------------------------------\\
    GetElements() {
       let id = this.$route.params.id;
      axios
         .get(`returns/sale/create_sell_return/${id}`)
        .then(response => {
          this.details = response.data.details;
          this.sale_return = response.data.sale_return;
          this.accounts = response.data.accounts || [];
          this.$set(this.sale_return, 'refund_cash_amount', 0);
          this.$set(this.sale_return, 'refund_bank_amount', 0);
          this.$set(this.sale_return, 'refund_easypaisa_amount', 0);
          this.$set(this.sale_return, 'refund_cash_account_id', null);
          this.$set(this.sale_return, 'refund_bank_account_id', null);
          this.$set(this.sale_return, 'refund_easypaisa_account_id', null);
          this.sale_return.date = new Date().toISOString().slice(0, 10);
          if (this.isExchange) this.sale_return.statut = 'received';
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
  }
};
</script>
