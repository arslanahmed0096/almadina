<template>
  <div class="main-content pricing-level-page">
    <breadcumb :page="isEditing ? 'Edit Fix Price Level' : 'Create Fix Price Level'" folder="Fix Price Level" />

    <b-card class="pricing-filter-card mb-4">
      <b-row align-v="end">
        <b-col lg="4" md="5">
          <b-form-group label="Brand *" label-for="fix-pricing-brand">
            <v-select
              id="fix-pricing-brand"
              v-model="selectedBrandId"
              :options="brands"
              :reduce="brand => brand.id"
              label="name"
              :loading="optionsLoading"
              :disabled="isEditing || optionsLoading || searching || submitting"
              placeholder="Choose Brand"
              @input="onBrandSelected"
            />
          </b-form-group>
        </b-col>

        <b-col lg="4" md="5">
          <b-form-group label="Category *" label-for="fix-pricing-category">
            <v-select
              id="fix-pricing-category"
              v-model="selectedCategoryId"
              :options="categories"
              :reduce="category => category.id"
              label="name"
              :loading="categoriesLoading"
              :disabled="isEditing || !selectedBrandId || categoriesLoading || searching || submitting"
              placeholder="Choose Category"
            />
          </b-form-group>
        </b-col>

        <b-col v-if="!isEditing" lg="2" md="2">
          <b-button
            block
            variant="primary"
            class="mb-3"
            :disabled="!canSearch || searching || submitting"
            @click="searchProducts"
          >
            <span v-if="searching" class="spinner sm spinner-white mr-2"></span>
            <lucide-icon v-else name="search" />
            {{ searching ? "Searching..." : "Search" }}
          </b-button>
        </b-col>

        <b-col lg="2" class="text-lg-right">
          <router-link to="/app/pricing-levels/fix-price" class="btn btn-outline-secondary mb-3">
            <lucide-icon name="list" /> Fix Price Levels
          </router-link>
        </b-col>
      </b-row>
    </b-card>

    <div v-if="searching" class="pricing-loading-card">
      <div class="spinner spinner-primary"></div>
    </div>

    <b-card v-else-if="hasSearched && !pricingRows.length" class="empty-pricing-state text-center">
      <lucide-icon name="package-x" />
      <h4>No products found</h4>
      <p class="text-muted mb-0">No products match the selected brand and category.</p>
    </b-card>

    <b-card v-else-if="pricingRows.length" class="pricing-results-card">
      <div class="results-heading">
        <div>
          <h4 class="mb-1">Products</h4>
          <span class="text-muted">
            {{ productCount }} product{{ productCount === 1 ? "" : "s" }} {{ isEditing ? "in this entry" : "found" }}
            <template v-if="variantRowCount"> | {{ variantRowCount }} variant rows</template>
            <template v-if="dirtyCount"> | {{ dirtyCount }} modified</template>
          </span>
        </div>
        <div class="results-heading-actions">
          <b-form-input
            v-model.trim="productSearch"
            size="sm"
            class="product-filter-input"
            placeholder="Filter by name or code..."
          />
          <b-button variant="primary" :disabled="!pricingRows.length || submitting" @click="saveFixPrices">
            <span v-if="submitting" class="spinner sm spinner-white mr-2"></span>
            <lucide-icon v-else name="save" />
            {{ submitting ? "Saving..." : (isEditing ? "Update Fix Price Level" : "Create Fix Price Level") }}
          </b-button>
        </div>
      </div>

      <div class="table-responsive pricing-table-wrap">
        <table class="table table-bordered table-hover pricing-table mb-0">
          <thead>
            <tr>
              <th rowspan="2" class="product-name-heading">
                <button type="button" class="name-sort-button" @click="toggleProductSort">
                  Name <lucide-icon :name="productSortType === 'asc' ? 'arrow-up' : 'arrow-down'" />
                </button>
              </th>
              <th rowspan="2">Code</th>
              <th rowspan="2">Brand</th>
              <th rowspan="2">Category</th>
              <th rowspan="2">Invoice Price (Per Item)</th>
              <th rowspan="2">Further Discounted Price</th>
              <th class="pricing-group-heading">Fix Price Level</th>
            </tr>
            <tr>
              <th>Fixed Price</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in filteredSortedRows" :key="row.row_key" :class="{ 'pricing-row-dirty': isDirty(row.row_key) }">
              <td class="product-name-cell">
                <strong>{{ row.name }}</strong>
                <small v-if="row.variant_name">
                  <span class="variant-badge">Variant</span> {{ row.variant_name }}
                </small>
              </td>
              <td>{{ row.code }}</td>
              <td>{{ row.brand || "N/D" }}</td>
              <td class="category-cell">{{ row.category || "N/D" }}</td>
              <td class="purchase-price-cell">{{ decimalPrice(row.purchase_price) }}</td>
              <td class="discounted-price-cell">{{ decimalPrice(discountedPurchasePrice(row)) }}</td>
              <td class="price-input-cell">
                <b-form-input
                  v-model.number="row.invoice_print_price"
                  type="number"
                  min="0"
                  step="0.01"
                  :disabled="submitting"
                  @input="markDirty(row.row_key)"
                />
              </td>
            </tr>
            <tr v-if="!filteredSortedRows.length">
              <td colspan="7" class="text-center text-muted py-4">No products match "{{ productSearch }}".</td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="results-footer">
        <span class="text-muted">
          <lucide-icon name="info" /> Changed rows are highlighted until saved.
        </span>
        <b-button variant="primary" :disabled="!pricingRows.length || submitting" @click="saveFixPrices">
          <span v-if="submitting" class="spinner sm spinner-white mr-2"></span>
          <lucide-icon v-else name="save" />
          {{ submitting ? "Saving..." : (isEditing ? "Update Fix Price Level" : "Create Fix Price Level") }}
        </b-button>
      </div>
    </b-card>

    <b-card v-else class="empty-pricing-state text-center">
      <lucide-icon name="sliders" />
      <h4>Choose a brand and category</h4>
      <p class="text-muted mb-0">Click Search to load all matching products and set their Fixed Price.</p>
    </b-card>
  </div>
</template>

<script>
export default {
  name: "FixPriceLevel",
  metaInfo() {
    return {
      title: this.isEditing ? "Edit Fix Price Level" : "Create Fix Price Level"
    };
  },
  data() {
    return {
      brands: [],
      categories: [],
      selectedBrandId: null,
      selectedCategoryId: null,
      pricingRows: [],
      optionsLoading: false,
      categoriesLoading: false,
      searching: false,
      submitting: false,
      hasSearched: false,
      dirtyRows: {},
      productSortType: "asc",
      productSearch: ""
    };
  },
  computed: {
    editingEntryId() {
      return Number(this.$route.params.id || 0);
    },
    isEditing() {
      return this.editingEntryId > 0;
    },
    canSearch() {
      return !!this.selectedBrandId && !!this.selectedCategoryId;
    },
    dirtyCount() {
      return Object.keys(this.dirtyRows).filter(key => this.dirtyRows[key]).length;
    },
    productCount() {
      return new Set(this.pricingRows.map(row => row.product_id)).size;
    },
    variantRowCount() {
      return this.pricingRows.filter(row => row.variant_id).length;
    },
    filteredSortedRows() {
      const term = (this.productSearch || "").trim().toLowerCase();
      const direction = this.productSortType === "desc" ? -1 : 1;
      const list = term
        ? this.pricingRows.filter(row =>
            String(row.name || "").toLowerCase().includes(term) ||
            String(row.code || "").toLowerCase().includes(term) ||
            String(row.variant_name || "").toLowerCase().includes(term)
          )
        : this.pricingRows;

      return list.slice().sort((left, right) => {
        const byName = String(left.name || "").localeCompare(String(right.name || ""), undefined, { sensitivity: "base" });
        if (byName !== 0) return byName * direction;
        return String(left.variant_name || "").localeCompare(String(right.variant_name || ""), undefined, { sensitivity: "base" }) * direction;
      });
    }
  },
  methods: {
    makeToast(variant, message, title) {
      this.$root.$bvToast.toast(message, { title, variant, solid: true });
    },
    errorMessage(error, fallback) {
      const response = (error && error.response && error.response.data)
        ? error.response.data
        : (error && typeof error === "object" ? error : null);
      if (response && response.errors) {
        const first = Object.values(response.errors)[0];
        if (Array.isArray(first) && first.length) return first[0];
      }
      if (response && response.message) return response.message;
      if (typeof error === "string" && error.trim()) return error;
      return fallback;
    },
    numericValue(value) {
      const number = Number(value);
      return Number.isFinite(number) ? number : 0;
    },
    decimalPrice(value) {
      return this.numericValue(value).toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
      });
    },
    discountedPurchasePrice(row) {
      const base = this.numericValue(row && row.purchase_price);
      const discounts = Array.isArray(row && row.further_discounts) ? row.further_discounts : [];
      if (!discounts.length) {
        return row && row.further_discounted_price !== undefined
          ? this.numericValue(row.further_discounted_price)
          : base;
      }
      const totalDiscount = discounts.reduce((sum, d) => {
        const val = Number(d && d.value);
        if (!Number.isFinite(val)) return sum;
        const amt = d.type === "percentage" ? base * val / 100 : val;
        return sum + Math.round(amt * 100) / 100;
      }, 0);
      return Math.round(Math.max(0, base - totalDiscount) * 100) / 100;
    },
    loadOptions(brandId) {
      const initialLoad = !brandId;
      this.optionsLoading = initialLoad;
      this.categoriesLoading = !initialLoad;

      return axios.get("pricing-level/options", {
        params: brandId ? { brand_id: brandId } : {}
      })
        .then(response => {
          if (Array.isArray(response.data.brands)) this.brands = response.data.brands;
          this.categories = Array.isArray(response.data.categories) ? response.data.categories : [];
        })
        .catch(error => {
          this.makeToast("danger", this.errorMessage(error, "Unable to load pricing filters."), this.$t("Failed"));
        })
        .finally(() => {
          this.optionsLoading = false;
          this.categoriesLoading = false;
        });
    },
    loadEntry(entryId) {
      this.searching = true;
      this.hasSearched = true;
      this.pricingRows = [];
      this.dirtyRows = {};
      return axios.get(`pricing-levels/${entryId}`)
        .then(response => {
          const entry = response.data.entry || {};
          this.selectedBrandId = entry.brand_id || null;
          this.selectedCategoryId = entry.category_id || null;
          return this.loadOptions(this.selectedBrandId).then(() => {
            const products = Array.isArray(response.data.products) ? response.data.products : [];
            this.pricingRows = this.normalizeRows(products);
          });
        })
        .catch(error => {
          this.makeToast("danger", this.errorMessage(error, "Unable to load fix price level entry."), this.$t("Failed"));
          this.$router.push("/app/pricing-levels/fix-price");
        })
        .finally(() => {
          this.searching = false;
        });
    },
    onBrandSelected(brandId) {
      this.selectedCategoryId = null;
      this.categories = [];
      this.pricingRows = [];
      this.dirtyRows = {};
      this.hasSearched = false;
      this.productSearch = "";
      if (brandId) this.loadOptions(brandId);
    },
    normalizeRows(products) {
      const rows = [];
      (products || []).forEach(product => {
        const common = {
          product_id: product.id,
          name: product.name,
          brand: product.brand,
          category: product.categories_display || product.category,
          product_type: product.product_type || product.type
        };

        const variants = Array.isArray(product.pricing_variants)
          ? product.pricing_variants
          : (Array.isArray(product.variants) ? product.variants : []);

        if (common.product_type === "is_variant" && variants.length) {
          variants.forEach(variant => {
            rows.push(Object.assign({}, common, {
              row_key: `product-${product.id}-variant-${variant.id}`,
              variant_id: variant.id,
              variant_name: variant.name,
              code: variant.code || product.code,
              purchase_price: this.numericValue(variant.purchase_price),
              further_discounts: Array.isArray(variant.further_discounts) ? variant.further_discounts : [],
              further_discounted_price: this.numericValue(
                variant.further_discounted_price !== undefined
                  ? variant.further_discounted_price
                  : variant.purchase_price
              ),
              invoice_print_price: this.numericValue(variant.invoice_print_price)
            }));
          });
          return;
        }

        rows.push(Object.assign({}, common, {
          row_key: `product-${product.id}`,
          variant_id: null,
          variant_name: "",
          code: product.code,
          purchase_price: this.numericValue(product.purchase_price),
          further_discounts: Array.isArray(product.further_discounts) ? product.further_discounts : [],
          further_discounted_price: this.numericValue(
            product.further_discounted_price !== undefined
              ? product.further_discounted_price
              : product.purchase_price
          ),
          invoice_print_price: this.numericValue(product.invoice_print_price)
        }));
      });
      return rows;
    },
    toggleProductSort() {
      this.productSortType = this.productSortType === "asc" ? "desc" : "asc";
    },
    markDirty(rowKey) {
      this.$set(this.dirtyRows, rowKey, true);
    },
    isDirty(rowKey) {
      return !!this.dirtyRows[rowKey];
    },
    searchProducts() {
      if (!this.canSearch || this.searching) {
        if (!this.canSearch) {
          this.makeToast("warning", "Please select both a brand and category.", this.$t("Warning") || "Warning");
        }
        return;
      }

      this.searching = true;
      this.hasSearched = true;
      this.pricingRows = [];
      this.dirtyRows = {};
      this.productSearch = "";

      axios.get("products", {
        params: {
          page: 1,
          limit: -1,
          SortField: "name",
          SortType: "asc",
          brand_id: this.selectedBrandId,
          category_id: this.selectedCategoryId,
          pricing_level: 1
        }
      })
        .then(response => {
          const products = Array.isArray(response.data.products) ? response.data.products : [];
          this.pricingRows = this.normalizeRows(products);
        })
        .catch(error => {
          this.makeToast("danger", this.errorMessage(error, "Unable to load products."), this.$t("Failed"));
        })
        .finally(() => {
          this.searching = false;
        });
    },
    saveFixPrices() {
      if (!this.pricingRows.length || this.submitting) return;

      for (const row of this.pricingRows) {
        const value = Number(row.invoice_print_price);
        if (!Number.isFinite(value) || value < 0) {
          this.makeToast("warning", `Enter a valid non-negative Fixed Price for ${row.name}.`, this.$t("Warning") || "Warning");
          return;
        }
      }

      this.submitting = true;
      const payload = {
        brand_id: this.selectedBrandId,
        category_id: this.selectedCategoryId,
        details: this.pricingRows.map(row => ({
          product_id: row.product_id,
          product_variant_id: row.variant_id || null,
          invoice_print_price: this.numericValue(row.invoice_print_price)
        }))
      };

      const request = this.isEditing
        ? axios.put(`pricing-levels/fix-price/${this.editingEntryId}`, payload)
        : axios.post("pricing-levels/fix-price", payload);

      request
        .then(response => {
          this.dirtyRows = {};
          this.makeToast(
            "success",
            (response.data && response.data.message) || (this.isEditing
              ? "Fix price level entry updated successfully."
              : "Fix price level entry created successfully."),
            this.$t("Success") || "Success"
          );
          this.$router.push("/app/pricing-levels/fix-price");
        })
        .catch(error => {
          this.makeToast("danger", this.errorMessage(error, "Unable to save fix price level."), this.$t("Failed"));
        })
        .finally(() => {
          this.submitting = false;
        });
    },
    initializePage() {
      this.selectedBrandId = null;
      this.selectedCategoryId = null;
      this.pricingRows = [];
      this.dirtyRows = {};
      this.hasSearched = false;
      this.productSearch = "";
      this.loadOptions().then(() => {
        if (this.isEditing) {
          this.loadEntry(this.editingEntryId);
        }
      });
    }
  },
  watch: {
    "$route.params.id"() {
      this.initializePage();
    }
  },
  created() {
    this.initializePage();
  }
};
</script>

<style scoped>
.pricing-filter-card,
.pricing-results-card,
.empty-pricing-state {
  border: 0;
  border-radius: 12px;
  box-shadow: 0 4px 18px rgba(31, 41, 55, 0.06);
}

.pricing-loading-card {
  display: flex;
  align-items: center;
  justify-content: center;
  min-height: 220px;
}

.empty-pricing-state {
  padding: 40px 24px;
}

.empty-pricing-state svg {
  width: 34px;
  height: 34px;
  margin-bottom: 12px;
  color: #7b3fb1;
}

.results-heading,
.results-footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  flex-wrap: wrap;
}

.results-heading {
  margin-bottom: 18px;
}

.results-heading-actions {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}

.product-filter-input {
  width: 220px;
}

.results-footer {
  margin-top: 18px;
}

.pricing-table-wrap {
  max-height: 68vh;
  overflow: auto;
  border-radius: 8px;
}

.pricing-table thead th {
  position: sticky;
  top: 0;
  z-index: 2;
  background: #f7f8fa;
  color: #1f2937;
  font-size: 13px;
  font-weight: 700;
  vertical-align: middle;
  white-space: nowrap;
}

.pricing-table thead tr:nth-child(2) th {
  top: 41px;
}

.pricing-group-heading {
  text-align: center;
  color: #ffffff !important;
  background: #7b3fb1 !important;
}

.product-name-heading {
  position: sticky;
  left: 0;
  z-index: 4;
  width: 200px;
  min-width: 200px;
  background: #f7f8fa !important;
}

.name-sort-button {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 0;
  color: inherit;
  font: inherit;
  font-weight: 700;
  border: 0;
  background: transparent;
}

.name-sort-button svg {
  width: 14px;
  height: 14px;
}

.product-name-cell {
  position: sticky;
  left: 0;
  z-index: 1;
  background: #ffffff;
  min-width: 200px;
}

.pricing-row-dirty {
  background-color: #fefce8 !important;
}

.pricing-row-dirty .product-name-cell {
  background-color: #fefce8;
}

.product-name-cell strong,
.product-name-cell small {
  display: block;
}

.product-name-cell small {
  margin-top: 5px;
  color: #72798a;
}

.variant-badge {
  display: inline-block;
  margin-right: 4px;
  padding: 2px 6px;
  border-radius: 9px;
  color: #6f38a1;
  background: #efe6f7;
  font-size: 10px;
  font-weight: 700;
  text-transform: uppercase;
}

.category-cell {
  min-width: 120px;
  max-width: 160px;
  white-space: pre-line;
}

.purchase-price-cell {
  min-width: 120px;
  font-weight: 700;
  color: #5f2d86;
  background: #f7f1fb;
}

.discounted-price-cell {
  min-width: 150px;
  font-weight: 700;
  color: #1f7a4d;
  background: #effaf4;
}

.price-input-cell {
  width: 140px;
  min-width: 140px;
}

.price-input-cell input {
  min-width: 110px;
  padding-right: 8px;
  padding-left: 8px;
}
</style>
