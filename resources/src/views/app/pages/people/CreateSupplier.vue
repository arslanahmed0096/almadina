<template>
  <div class="main-content">
    <breadcumb :page="$t('Add')" :folder="$t('Suppliers')"/>
    
    <validation-observer ref="Create_Provider">
      <b-card>
        <b-form @submit.prevent="Submit_Provider">
          <b-row>
            <!-- Provider Name -->
            <b-col md="6" sm="12">
              <validation-provider
                name="Name Provider"
                :rules="{ required: true}"
                v-slot="validationContext"
              >
                <b-form-group :label="$t('SupplierName') + ' ' + '*'">
                  <b-form-input
                    :state="getValidationState(validationContext)"
                    aria-describedby="name-feedback"
                    label="name"
                    v-model="provider.name"
                    :placeholder="$t('SupplierName')"
                  ></b-form-input>
                  <b-form-invalid-feedback id="name-feedback">{{ validationContext.errors[0] }}</b-form-invalid-feedback>
                </b-form-group>
              </validation-provider>
            </b-col>

            <!-- Account Title -->
            <b-col md="6" sm="12">
              <b-form-group :label="$t('Account_Title')">
                <b-form-input
                  label="account_title"
                  v-model="provider.account_title"
                  :placeholder="$t('Account_Title')"
                ></b-form-input>
              </b-form-group>
            </b-col>

             <!-- Provider Email -->
            <b-col md="6" sm="12">
                <b-form-group :label="$t('Email')">
                  <b-form-input
                    label="email"
                    v-model="provider.email"
                    :placeholder="$t('Email')"
                  ></b-form-input>
                </b-form-group>
            </b-col>

            <!-- Provider Phone -->
            <b-col md="6" sm="12">
                <b-form-group :label="$t('Phone')">
                  <b-form-input
                    label="Phone"
                    v-model="provider.phone"
                    :placeholder="$t('Phone')"
                  ></b-form-input>
                </b-form-group>
            </b-col>

            <!-- Provider Country -->
            <b-col md="6" sm="12">
                <b-form-group :label="$t('Country')">
                  <b-form-input
                    label="Country"
                    v-model="provider.country"
                    :placeholder="$t('Country')"
                  ></b-form-input>
                </b-form-group>
            </b-col>

            <!-- Provider City -->
            <b-col md="6" sm="12">
                <b-form-group :label="$t('City')">
                  <b-form-input
                    label="City"
                    v-model="provider.city"
                    :placeholder="$t('City')"
                  ></b-form-input>
                </b-form-group>
            </b-col>

            <!-- Provider Tax_Number -->
            <b-col md="6" sm="12">
                <b-form-group :label="$t('Tax_Number')">
                  <b-form-input
                    label="Tax_Number"
                    v-model="provider.tax_number"
                    :placeholder="$t('Tax_Number')"
                  ></b-form-input>
                </b-form-group>
            </b-col>

            <!-- Opening Balance (Previous Dues) -->
            <b-col md="4" sm="12"><b-form-group label="Tax status"><b-form-select v-model="provider.tax_status" :options="[{value:'gst',text:'GST Registered'},{value:'non_gst',text:'Non-GST'}]" /></b-form-group></b-col>
            <b-col v-if="provider.tax_status === 'gst'" md="4" sm="12"><b-form-group label="GST / STRN number"><b-form-input v-model="provider.strn_number" /></b-form-group></b-col>
            <b-col v-if="provider.tax_status === 'gst'" md="4" sm="12"><b-form-group label="NTN number"><b-form-input v-model="provider.ntn_number" /></b-form-group></b-col>

            <!-- Categories supplied -->
            <b-col md="12" sm="12">
              <b-form-group label="Item categories supplied">
                <v-select
                  v-model="provider.category_ids"
                  @input="onCategoriesChanged"
                  multiple
                  :close-on-select="false"
                  :reduce="option => option.value"
                  :options="categoryOptions"
                  placeholder="Choose one or more item categories"
                />
                <small class="text-muted">Select the categories of items this supplier provides.</small>
              </b-form-group>
            </b-col>

            <b-col md="6" sm="12">
              <b-form-group label="Supplier credit terms">
                <b-form-select
                  v-model="provider.credit_terms_mode"
                  :options="[
                    { value: 'invoice', text: 'One credit period per purchase invoice' },
                    { value: 'category', text: 'Credit period depends on product category' }
                  ]"
                />
              </b-form-group>
            </b-col>
            <b-col md="6" sm="12">
              <b-form-group label="Default credit days">
                <b-form-select v-model.number="provider.credit_days" :options="creditDayOptions" />
                <small class="text-muted">Used for invoice-wide terms and categories without a specific period.</small>
              </b-form-group>
            </b-col>
            <b-col v-if="provider.credit_terms_mode === 'category' && provider.category_ids.length" md="12">
              <b-form-group label="Credit days by supplied category">
                <div v-for="category in selectedCategories" :key="category.id" class="d-flex align-items-center mb-2">
                  <span class="flex-grow-1">{{ category.name }}</span>
                  <b-form-select v-model.number="provider.category_credit_days[category.id]" :options="creditDayOptions" class="category-credit-days" />
                </div>
              </b-form-group>
            </b-col>

            <!-- Opening Balance (Previous Dues) -->
            <b-col v-if="canManageOpeningBalance" md="6" sm="12">
                <b-form-group :label="$t('Opening_Balance_Previous_Dues')">
                  <b-form-input
                    type="number"
                    step="0.01"
                    :label="$t('Opening_Balance')"
                    v-model="provider.opening_balance"
                    placeholder="0.00"
                  ></b-form-input>
                  <small class="text-muted">{{$t('Enter_the_supplier_previous_outstanding_balance_from_before_system_start')}}</small>
                </b-form-group>
            </b-col>

            <!-- Credit Limit -->
            <b-col md="6" sm="12">
                <b-form-group :label="$t('Credit_Limit')">
                  <b-form-input
                    type="number"
                    step="0.01"
                    :label="$t('Credit_Limit')"
                    v-model="provider.credit_limit"
                    placeholder="0.00"
                  ></b-form-input>
                  <small class="text-muted">{{$t('Maximum_credit_amount_allowed_for_this_supplier_0_means_No_limit')}}</small>
                </b-form-group>
            </b-col>

            <!-- Provider Adress -->
            <b-col md="12" sm="12">
                <b-form-group :label="$t('Adress')">
                  <textarea
                    label="Adress"
                    class="form-control"
                    rows="4"
                    v-model="provider.adresse"
                    :placeholder="$t('Adress')"
                 ></textarea>
                </b-form-group>
            </b-col>

            <!-- Custom Fields -->
            <b-col md="12" sm="12" class="mt-4">
              <CustomFieldsForm
                entity-type="provider"
                v-model="customFieldValues"
              />
            </b-col>

            <!-- Supplier Discounts Checkboxes (Bottom) -->
            <b-col md="12" sm="12" class="mt-3">
              <div class="p-3 rounded" style="background: #f8fafc; border: 1px solid #e2e8f0;">
                <h6 class="font-weight-bold mb-2" style="color: #0f766e;">Supplier Discounts</h6>
                <b-row>
                  <b-col md="6" sm="12" class="mb-2 mb-md-0">
                    <div class="d-flex align-items-center justify-content-between p-2 rounded bg-white border">
                      <b-form-checkbox
                        :checked="provider.on_invoice_discount_ids.length > 0"
                        @change="onToggleDiscountCheckbox('on_invoice', $event)"
                        class="font-weight-bold mb-0"
                      >
                        On Invoice Discount
                        <span v-if="provider.on_invoice_discount_ids.length" class="badge badge-primary ml-1">
                          {{ provider.on_invoice_discount_ids.length }}
                        </span>
                      </b-form-checkbox>
                      <b-button size="sm" variant="outline-primary" type="button" @click="openDiscountModal('on_invoice')">
                        Select
                      </b-button>
                    </div>
                    <div v-if="selectedOnInvoiceDiscounts.length" class="mt-2 d-flex flex-wrap" style="gap: 4px;">
                      <span
                        v-for="d in selectedOnInvoiceDiscounts"
                        :key="'oi-tag-' + d.id"
                        class="badge badge-primary px-2 py-1"
                        style="font-size: 0.74rem;"
                      >{{ d.name }}</span>
                    </div>
                  </b-col>

                  <b-col md="6" sm="12">
                    <div class="d-flex align-items-center justify-content-between p-2 rounded bg-white border">
                      <b-form-checkbox
                        :checked="provider.further_discount_ids.length > 0"
                        @change="onToggleDiscountCheckbox('further_discount', $event)"
                        class="font-weight-bold mb-0"
                      >
                        Further Discounts
                        <span v-if="provider.further_discount_ids.length" class="badge badge-info ml-1">
                          {{ provider.further_discount_ids.length }}
                        </span>
                      </b-form-checkbox>
                      <b-button size="sm" variant="outline-info" type="button" @click="openDiscountModal('further_discount')">
                        Select
                      </b-button>
                    </div>
                    <div v-if="selectedFurtherDiscounts.length" class="mt-2 d-flex flex-wrap" style="gap: 4px;">
                      <span
                        v-for="d in selectedFurtherDiscounts"
                        :key="'fd-tag-' + d.id"
                        class="badge badge-info px-2 py-1"
                        style="font-size: 0.74rem;"
                      >{{ d.name }}</span>
                    </div>
                  </b-col>
                </b-row>
              </div>
            </b-col>

            <b-col md="12" class="mt-3">
                <b-button variant="primary" type="submit" :disabled="SubmitProcessing"><lucide-icon class="me-2 font-weight-bold" name="check" /> {{$t('submit')}}</b-button>
                <b-button variant="secondary" class="ml-2" @click="$router.push({ name: 'Suppliers' })">{{$t('Cancel')}}</b-button>
                  <div v-once class="typo__p" v-if="SubmitProcessing">
                    <div class="spinner sm spinner-primary mt-3"></div>
                  </div>
            </b-col>

          </b-row>
        </b-form>
      </b-card>
    </validation-observer>

    <!-- Supplier Discount Selection Modal -->
    <b-modal
      id="supplier-discount-picker-modal"
      :title="activeDiscountType === 'on_invoice' ? 'Select On Invoice Discounts' : 'Select Further Discounts'"
      hide-footer
      size="md"
    >
      <div class="d-flex align-items-center mb-3" style="gap: 8px;">
        <b-form-input
          v-model.trim="discountSearch"
          size="sm"
          placeholder="Search discount name..."
          class="flex-grow-1"
        />
        <b-button
          size="sm"
          variant="primary"
          type="button"
          title="Add New Discount"
          @click="toggleQuickAddDiscount"
          class="d-flex align-items-center justify-content-center px-2"
        >
          <lucide-icon name="plus" :size="15" />
        </b-button>
        <b-button
          size="sm"
          variant="outline-secondary"
          type="button"
          title="Refresh Discount List"
          :disabled="refreshingDiscounts"
          @click="refreshDiscounts"
          class="d-flex align-items-center justify-content-center px-2"
        >
          <b-spinner v-if="refreshingDiscounts" small />
          <lucide-icon v-else name="refresh-cw" :size="15" />
        </b-button>
      </div>

      <!-- Quick Add Discount Inline Form -->
      <div v-if="showQuickAddDiscount" class="p-3 mb-3 rounded border bg-light">
        <div class="font-weight-bold text-primary small mb-2">Add New Discount</div>
        <b-form-group label="Discount Name *" label-size="sm" class="mb-2">
          <b-form-input
            v-model.trim="quickDiscount.name"
            size="sm"
            placeholder="e.g. Cash Discount, Trade Offer"
            @keyup.enter="saveQuickDiscount"
          />
        </b-form-group>
        <b-form-group label="Description (Optional)" label-size="sm" class="mb-2">
          <b-form-input
            v-model.trim="quickDiscount.description"
            size="sm"
            placeholder="Optional description..."
            @keyup.enter="saveQuickDiscount"
          />
        </b-form-group>
        <div class="d-flex justify-content-end" style="gap: 6px;">
          <b-button
            size="sm"
            variant="outline-secondary"
            type="button"
            :disabled="savingQuickDiscount"
            @click="showQuickAddDiscount = false"
          >
            Cancel
          </b-button>
          <b-button
            size="sm"
            variant="primary"
            type="button"
            :disabled="savingQuickDiscount || !quickDiscount.name"
            @click="saveQuickDiscount"
          >
            <b-spinner v-if="savingQuickDiscount" small class="mr-1" />
            Save & Select
          </b-button>
        </div>
      </div>

      <div v-if="!modalDiscountList.length" class="text-center text-muted py-4 small">
        No available discounts to select.
      </div>
      <div v-else style="max-height: 360px; overflow-y: auto;">
        <div
          v-for="d in modalDiscountList"
          :key="'pick-' + d.id"
          class="d-flex align-items-center p-2 border-bottom"
        >
          <b-form-checkbox
            :checked="isDiscountChecked(d.id)"
            @change="toggleModalDiscount(d.id, $event)"
            class="mb-0 w-100"
          >
            <span class="font-weight-bold text-dark">{{ d.name }}</span>
          </b-form-checkbox>
        </div>
      </div>
      <div class="d-flex justify-content-between align-items-center mt-3 pt-2 border-top">
        <small class="text-muted">
          {{ activeDiscountType === 'on_invoice' ? provider.on_invoice_discount_ids.length : provider.further_discount_ids.length }} selected
        </small>
        <b-button variant="primary" size="sm" type="button" @click="$bvModal.hide('supplier-discount-picker-modal')">
          Done
        </b-button>
      </div>
    </b-modal>
  </div>
</template>

<script>
import CustomFieldsForm from "../../../../components/CustomFieldsForm.vue";

export default {
  components: {
    CustomFieldsForm
  },
  metaInfo: {
    title: "Create Supplier"
  },
  data() {
    return {
      SubmitProcessing: false,
      customFieldValues: {},
      categories: [],
      discounts: [],
      activeDiscountType: "on_invoice",
      discountSearch: "",
      refreshingDiscounts: false,
      showQuickAddDiscount: false,
      savingQuickDiscount: false,
      quickDiscount: {
        name: "",
        description: ""
      },
      provider: {
        id: "",
          account_title: "",
        name: "",
        phone: "",
        email: "",
        tax_number: "",
        tax_status: "non_gst",
        strn_number: "",
        ntn_number: "",
        category_ids: [],
        credit_terms_mode: "invoice",
        credit_days: 15,
        category_credit_days: {},
        on_invoice_discount_ids: [],
        further_discount_ids: [],
        country: "",
        city: "",
        adresse: "",
        opening_balance: 0,
        credit_limit: 0
      },
    };
  },

  methods: {
    onCategoriesChanged(categoryIds) {
      (categoryIds || []).forEach(categoryId => {
        if (!this.provider.category_credit_days[categoryId]) {
          this.$set(this.provider.category_credit_days, categoryId, this.provider.credit_days);
        }
      });
    },

    Get_Category_Options() {
      axios
        .get("providers/category-options")
        .then(response => {
          this.categories = response.data.categories || [];
          this.discounts = response.data.discounts || [];
        })
        .catch(() => {
          this.categories = [];
          this.makeToast("danger", "Failed to load item categories", this.$t("Failed"));
        });
    },

    //------------- Submit Validation Create Provider
    Submit_Provider() {
      this.$refs.Create_Provider.validate().then(success => {
        if (!success) {
          this.makeToast(
            "danger",
            this.$t("Please_fill_the_form_correctly"),
            this.$t("Failed")
          );
        } else {
          this.Create_Provider();
        }
      });
    },

    //---------------------------- Create Provider  -----------------------\\
    Create_Provider() {
      this.SubmitProcessing = true;
      const payload = {
        account_title: this.provider.account_title,
        name: this.provider.name,
        email: this.provider.email,
        phone: this.provider.phone,
        tax_number: this.provider.tax_number,
        tax_status: this.provider.tax_status,
        strn_number: this.provider.strn_number,
        ntn_number: this.provider.ntn_number,
        category_ids: this.provider.category_ids,
        credit_terms_mode: this.provider.credit_terms_mode,
        credit_days: this.provider.credit_days,
        category_credit_days: this.provider.category_credit_days,
        on_invoice_discount_ids: this.provider.on_invoice_discount_ids,
        further_discount_ids: this.provider.further_discount_ids,
        country: this.provider.country,
        city: this.provider.city,
        adresse: this.provider.adresse,
        credit_limit: parseFloat(this.provider.credit_limit) || 0
      };
      if (this.canManageOpeningBalance) {
        payload.opening_balance = parseFloat(this.provider.opening_balance) || 0;
      }
      axios
        .post("providers", payload)
        .then(response => {
          const providerId = response.data.id || response.data.provider?.id;
          
          if (!providerId) {
            this.makeToast("danger", this.$t("Failed_to_get_provider_id"), this.$t("Failed"));
            this.SubmitProcessing = false;
            return;
          }

          // Save custom field values if any (even if empty, to save default values)
          if (Object.keys(this.customFieldValues).length > 0) {
            return axios.post("custom-field-values", {
              entity_type: "App\\Models\\Provider",
              entity_id: providerId,
              values: this.customFieldValues
            }).then(() => {
              this.makeToast(
                "success",
                this.$t("Successfully_Created"),
                this.$t("Success")
              );
              this.SubmitProcessing = false;
              this.$router.push({ name: 'Suppliers' });
            }).catch(cfError => {
              console.error('Error saving custom field values:', cfError);
              // Still show success for provider creation, but log the error
              this.makeToast(
                "success",
                this.$t("Successfully_Created"),
                this.$t("Success")
              );
              this.SubmitProcessing = false;
              this.$router.push({ name: 'Suppliers' });
            });
          } else {
            this.makeToast(
              "success",
              this.$t("Successfully_Created"),
              this.$t("Success")
            );
            this.SubmitProcessing = false;
            this.$router.push({ name: 'Suppliers' });
          }
        })
        .catch(error => {
          console.error('Error creating provider:', error);
          this.makeToast("danger", this.$t("InvalidData"), this.$t("Failed"));
          this.SubmitProcessing = false;
        });
    },

    onToggleDiscountCheckbox(type, checked) {
      if (checked) {
        this.openDiscountModal(type);
      } else if (type === "on_invoice") {
        this.provider.on_invoice_discount_ids = [];
      } else {
        this.provider.further_discount_ids = [];
      }
    },

    openDiscountModal(type) {
      this.activeDiscountType = type;
      this.discountSearch = "";
      this.showQuickAddDiscount = false;
      this.quickDiscount = { name: "", description: "" };
      this.$bvModal.show("supplier-discount-picker-modal");
    },

    toggleQuickAddDiscount() {
      this.showQuickAddDiscount = !this.showQuickAddDiscount;
      if (this.showQuickAddDiscount) {
        this.quickDiscount = { name: "", description: "" };
      }
    },

    refreshDiscounts() {
      this.refreshingDiscounts = true;
      axios
        .get("providers/category-options")
        .then(response => {
          this.categories = response.data.categories || this.categories;
          this.discounts = response.data.discounts || [];
          this.makeToast("success", "Discount list refreshed", this.$t("Success"));
        })
        .catch(() => {
          this.makeToast("danger", "Failed to refresh discount list", this.$t("Failed"));
        })
        .finally(() => {
          this.refreshingDiscounts = false;
        });
    },

    saveQuickDiscount() {
      const name = (this.quickDiscount.name || "").trim();
      if (!name) {
        this.makeToast("danger", "Discount name is required", this.$t("Failed"));
        return;
      }
      this.savingQuickDiscount = true;
      axios
        .post("purchase-discounts", {
          name,
          description: (this.quickDiscount.description || "").trim() || null,
          status: "active"
        })
        .then(response => {
          const created = response.data && response.data.discount ? response.data.discount : null;
          if (created && created.id) {
            const exists = (this.discounts || []).some(d => Number(d.id) === Number(created.id));
            if (!exists) {
              this.discounts.push({
                id: Number(created.id),
                name: created.name,
                category: created.category || null
              });
              this.discounts.sort((a, b) => String(a.name || "").localeCompare(String(b.name || "")));
            }
            this.toggleModalDiscount(created.id, true);
          } else {
            this.refreshDiscounts();
          }
          this.quickDiscount = { name: "", description: "" };
          this.showQuickAddDiscount = false;
          this.makeToast("success", "Discount added and selected", this.$t("Success"));
        })
        .catch(error => {
          const msg =
            error?.response?.data?.errors?.name?.[0] ||
            error?.response?.data?.message ||
            "Failed to create discount";
          this.makeToast("danger", msg, this.$t("Failed"));
        })
        .finally(() => {
          this.savingQuickDiscount = false;
        });
    },

    isDiscountChecked(discountId) {
      const list = this.activeDiscountType === "on_invoice"
        ? this.provider.on_invoice_discount_ids
        : this.provider.further_discount_ids;
      return (list || []).map(Number).includes(Number(discountId));
    },

    toggleModalDiscount(discountId, checked) {
      const id = Number(discountId);
      const key = this.activeDiscountType === "on_invoice"
        ? "on_invoice_discount_ids"
        : "further_discount_ids";
      const current = (this.provider[key] || []).map(Number);
      if (checked) {
        if (!current.includes(id)) current.push(id);
      } else {
        const idx = current.indexOf(id);
        if (idx !== -1) current.splice(idx, 1);
      }
      this.$set(this.provider, key, current);
    },

    //------ Event Validation State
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
  },

  computed: {
    canManageOpeningBalance() {
      const permissions = this.$store.getters.currentUserPermissions || [];
      return permissions.includes('supplier_opening_balance');
    },
    creditDayOptions() {
      return [5, 10, 15, 20, 30].map(days => ({ value: days, text: `${days} days` }));
    },
    selectedCategories() {
      return this.categories.filter(category => this.provider.category_ids.includes(category.id));
    },
    categoryOptions() {
      return this.categories.map(category => ({
        label: category.name,
        value: category.id
      }));
    },
    discountOptions() {
      return (this.discounts || []).map(d => ({
        label: d.name,
        value: d.id
      }));
    },
    selectedOnInvoiceDiscounts() {
      const ids = (this.provider.on_invoice_discount_ids || []).map(Number);
      return (this.discounts || []).filter(d => ids.includes(Number(d.id)));
    },
    selectedFurtherDiscounts() {
      const ids = (this.provider.further_discount_ids || []).map(Number);
      return (this.discounts || []).filter(d => ids.includes(Number(d.id)));
    },
    modalDiscountList() {
      const excludeIds = this.activeDiscountType === "on_invoice"
        ? (this.provider.further_discount_ids || []).map(Number)
        : (this.provider.on_invoice_discount_ids || []).map(Number);
      const q = (this.discountSearch || "").toLowerCase();
      return (this.discounts || []).filter(d => {
        if (excludeIds.includes(Number(d.id))) return false;
        if (q && !String(d.name || "").toLowerCase().includes(q)) return false;
        return true;
      });
    }
  },

  //----------------------------- Created function-------------------
  created: function() {
    this.Get_Category_Options();
    // Reset form on component creation
    this.provider = {
      id: "",
      name: "",
      phone: "",
      email: "",
      tax_number: "",
      tax_status: "non_gst",
      strn_number: "",
      ntn_number: "",
      category_ids: [],
      credit_terms_mode: "invoice",
      credit_days: 15,
      category_credit_days: {},
      on_invoice_discount_ids: [],
      further_discount_ids: [],
      country: "",
      city: "",
      adresse: "",
      opening_balance: 0,
      credit_limit: 0
    };
  },

};
</script>
