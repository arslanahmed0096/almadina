<template>
  <div class="main-content">
    <breadcumb :page="'Bulk Product Images'" :folder="'Products'" />

    <!-- Summary Stats -->
    <b-row class="mb-3">
      <b-col md="3" sm="6" class="mb-2">
        <b-card class="h-100 shadow-sm border-0">
          <div class="text-muted small">Total Active Products</div>
          <div class="h4 font-weight-bold mb-0">{{ stats.total_products.toLocaleString() }}</div>
        </b-card>
      </b-col>
      <b-col md="3" sm="6" class="mb-2">
        <b-card class="h-100 shadow-sm border-0">
          <div class="text-muted small">Real Uploaded Photos</div>
          <div class="h4 font-weight-bold text-success mb-0">{{ stats.real_images.toLocaleString() }}</div>
        </b-card>
      </b-col>
      <b-col md="3" sm="6" class="mb-2">
        <b-card class="h-100 shadow-sm border-0">
          <div class="text-muted small">Using Dummy / Placeholder</div>
          <div class="h4 font-weight-bold text-warning mb-0">{{ stats.dummy_images.toLocaleString() }}</div>
        </b-card>
      </b-col>
      <b-col md="3" sm="6" class="mb-2">
        <b-card class="h-100 shadow-sm border-0">
          <div class="text-muted small">Website Homepage Products</div>
          <div class="h4 font-weight-bold text-primary mb-0">{{ stats.homepage_products.toLocaleString() }}</div>
        </b-card>
      </b-col>
    </b-row>

    <b-card class="shadow-sm border-0">
      <b-tabs v-model="activeTab" content-class="pt-3">
        <!-- TAB 1: BULK UPLOAD BY SKU / MODEL / ZIP -->
        <b-tab title="Bulk Upload (Multiple Images or ZIP)">
          <div
            class="p-3 rounded border mb-3"
            style="background: #f8f9fc; border-color: #e2e8f0 !important; color: #1f2937;"
          >
            <div class="font-weight-bold mb-1">How Automatic Matching Works</div>
            <ul class="mb-0 pl-3 small" style="color: #374151;">
              <li>Name each image file using the product's <strong>Item Code / SKU</strong> (e.g. <code>AME-AIR-260070.jpg</code>), exact product name, or a unique model number (e.g. <code>DW-9200.jpg</code>).</li>
              <li>Select <strong>multiple image files</strong> (<code>.jpg</code>, <code>.jpeg</code>, <code>.png</code>, <code>.webp</code>) or upload a single <strong><code>.zip</code> archive</strong> containing all photos.</li>
              <li>Matched photos are saved as the product's main photo and immediately appear on both the POS/ERP and the online website.</li>
            </ul>
          </div>

          <b-row>
            <b-col md="6" class="mb-3">
              <b-form-group label="Select Multiple Image Files (.jpg, .png, .webp)">
                <b-form-file
                  v-model="selectedFiles"
                  multiple
                  accept=".jpg,.jpeg,.png,.webp"
                  placeholder="Choose image files or drop them here..."
                  drop-placeholder="Drop image files here..."
                />
                <small class="text-muted" v-if="selectedFiles && selectedFiles.length">
                  {{ selectedFiles.length }} image file(s) selected
                </small>
              </b-form-group>
            </b-col>

            <b-col md="6" class="mb-3">
              <b-form-group label="Or Upload a ZIP Folder (.zip, up to 100MB)">
                <b-form-file
                  v-model="selectedArchive"
                  accept=".zip"
                  placeholder="Choose a .zip archive..."
                  drop-placeholder="Drop .zip archive here..."
                />
                <small class="text-muted" v-if="selectedArchive">
                  Archive selected: {{ selectedArchive.name }}
                </small>
              </b-form-group>
            </b-col>
          </b-row>

          <div class="d-flex flex-wrap align-items-center justify-content-between mb-3">
            <b-form-checkbox v-model="overwriteExisting" class="mb-2 mb-md-0">
              Replace existing real product photos (if unchecked, only dummy/placeholder photos are replaced)
            </b-form-checkbox>

            <div>
              <b-button
                variant="outline-secondary"
                size="sm"
                class="mr-2"
                :disabled="bulkUploading"
                @click="clearBulkSelection"
              >
                Clear
              </b-button>
              <b-button
                variant="primary"
                :disabled="bulkUploading || (!hasBulkFiles)"
                @click="submitBulkUpload"
              >
                <span v-if="bulkUploading">Uploading &amp; Matching...</span>
                <span v-else>Upload &amp; Match Photos</span>
              </b-button>
            </div>
          </div>

          <!-- Bulk Upload Result Report -->
          <div
            v-if="bulkResult"
            class="mt-3 p-3 rounded border"
            style="background: #f8f9fc; border-color: #cbd5e1 !important; color: #1f2937;"
          >
            <div class="d-flex flex-wrap align-items-center mb-2">
              <span class="badge badge-success mr-2 p-2">
                Updated: {{ bulkResult.summary.updated_count }}
              </span>
              <span class="badge badge-warning mr-2 p-2">
                Skipped: {{ bulkResult.summary.skipped_count }}
              </span>
              <span class="badge badge-danger mr-2 p-2">
                Unmatched: {{ bulkResult.summary.unmatched_count }}
              </span>
              <span class="small text-muted">
                (Total scanned: {{ bulkResult.summary.total_files }})
              </span>
            </div>

            <div v-if="bulkResult.updated && bulkResult.updated.length" class="mt-3">
              <div class="font-weight-bold small mb-2 text-success">Matched &amp; Updated Products</div>
              <div class="table-responsive" style="max-height: 260px; overflow-y: auto;">
                <table class="table table-sm table-bordered bg-white mb-0">
                  <thead>
                    <tr>
                      <th style="width: 64px;">Photo</th>
                      <th>File</th>
                      <th>Item Code</th>
                      <th>Product Name</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(row, idx) in bulkResult.updated" :key="'u-' + idx">
                      <td class="text-center">
                        <img :src="row.image_url" alt="" style="width: 44px; height: 44px; object-fit: contain; background: #fff; border: 1px solid #e5e7eb; border-radius: 4px;" />
                      </td>
                      <td class="small">{{ row.file }}</td>
                      <td class="small"><code>{{ row.code }}</code></td>
                      <td class="small">{{ row.name }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>

            <div v-if="bulkResult.unmatched && bulkResult.unmatched.length" class="mt-3">
              <div class="font-weight-bold small mb-1 text-danger">
                Unmatched Filenames (rename to product Item Code / SKU and re-upload)
              </div>
              <div class="small" style="color: #7f1d1d;">
                {{ bulkResult.unmatched.join(', ') }}
              </div>
            </div>
          </div>
        </b-tab>

        <!-- TAB 2: QUICK INDIVIDUAL PRODUCT PHOTO UPLOADER -->
        <b-tab title="Quick Update by Product (Homepage &amp; Search)">
          <b-row class="mb-3 align-items-end">
            <b-col md="3" sm="6" class="mb-2">
              <label class="small text-muted mb-1">Show Products</label>
              <b-form-select
                v-model="filters.scope"
                :options="scopeOptions"
                @change="loadProducts(1)"
              />
            </b-col>
            <b-col md="3" sm="6" class="mb-2">
              <label class="small text-muted mb-1">Category</label>
              <b-form-select
                v-model="filters.category_id"
                :options="categoryOptions"
                @change="loadProducts(1)"
              />
            </b-col>
            <b-col md="4" sm="8" class="mb-2">
              <label class="small text-muted mb-1">Search by Item Code or Model Name</label>
              <b-form-input
                v-model="filters.search"
                placeholder="e.g. AME-REF, TCL, Dawlance..."
                @input="onSearchInput"
              />
            </b-col>
            <b-col md="2" sm="4" class="mb-2">
              <b-button variant="outline-primary" block @click="loadProducts(1)">
                Refresh
              </b-button>
            </b-col>
          </b-row>

          <div v-if="loadingList" class="text-center py-5 text-muted">
            Loading products...
          </div>

          <div v-else class="table-responsive">
            <table class="table table-hover table-bordered align-middle mb-2">
              <thead style="background: #f8f9fc; color: #1f2937;">
                <tr>
                  <th style="width: 78px;">Photo</th>
                  <th>Item Code &amp; Model</th>
                  <th>Category / Brand</th>
                  <th>Status</th>
                  <th style="width: 170px;">Upload Photo</th>
                </tr>
              </thead>
              <tbody>
                <tr v-if="!items.length">
                  <td colspan="5" class="text-center text-muted py-4">
                    No products matched your filter.
                  </td>
                </tr>
                <tr v-for="item in items" :key="item.id">
                  <td class="text-center">
                    <img
                      :src="item.image_url"
                      :alt="item.name"
                      style="width: 56px; height: 56px; object-fit: contain; background: #fff; border: 1px solid #e5e7eb; border-radius: 6px; padding: 2px;"
                    />
                  </td>
                  <td>
                    <div class="font-weight-bold" style="color: #111827;">{{ item.name }}</div>
                    <div class="small text-muted">
                      <code>{{ item.code }}</code>
                      <span v-if="item.price > 0"> · Rs {{ Number(item.price).toLocaleString() }}</span>
                    </div>
                    <div v-if="item.collections && item.collections.length" class="mt-1">
                      <span
                        v-for="col in item.collections"
                        :key="col"
                        class="badge badge-info mr-1"
                      >
                        {{ col }}
                      </span>
                    </div>
                  </td>
                  <td class="small">
                    <div>{{ item.category_name }}</div>
                    <div class="text-muted">{{ item.brand_name }}</div>
                  </td>
                  <td>
                    <span v-if="item.is_dummy" class="badge badge-warning">Dummy Image</span>
                    <span v-else class="badge badge-success">Real Photo</span>
                  </td>
                  <td>
                    <input
                      :ref="'fileInput_' + item.id"
                      type="file"
                      accept=".jpg,.jpeg,.png,.webp"
                      style="display: none;"
                      @change="onSingleFilePicked($event, item)"
                    />
                    <b-button
                      size="sm"
                      variant="primary"
                      block
                      :disabled="uploadingSingleId === item.id"
                      @click="triggerSinglePicker(item.id)"
                    >
                      <span v-if="uploadingSingleId === item.id">Uploading...</span>
                      <span v-else>{{ item.is_dummy ? 'Upload Photo' : 'Replace Photo' }}</span>
                    </b-button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Pagination -->
          <div class="d-flex flex-wrap align-items-center justify-content-between mt-3" v-if="meta.total > 0">
            <div class="small text-muted">
              Showing page {{ meta.current_page }} of {{ meta.last_page }} ({{ meta.total.toLocaleString() }} products)
            </div>
            <b-pagination
              v-model="meta.current_page"
              :total-rows="meta.total"
              :per-page="meta.per_page"
              size="sm"
              class="mb-0"
              @change="loadProducts"
            />
          </div>
        </b-tab>
      </b-tabs>
    </b-card>
  </div>
</template>

<script>
import NProgress from "nprogress";

export default {
  metaInfo: {
    title: "Bulk Product Images"
  },
  data() {
    return {
      activeTab: 0,
      selectedFiles: [],
      selectedArchive: null,
      overwriteExisting: false,
      bulkUploading: false,
      bulkResult: null,

      loadingList: false,
      uploadingSingleId: null,
      items: [],
      categories: [],
      searchTimer: null,
      filters: {
        scope: "homepage",
        category_id: "",
        search: ""
      },
      meta: {
        current_page: 1,
        last_page: 1,
        per_page: 25,
        total: 0
      },
      stats: {
        total_products: 0,
        real_images: 0,
        dummy_images: 0,
        homepage_products: 0
      },
      scopeOptions: [
        { value: "homepage", text: "Website Homepage Products (Featured / Deals / Top)" },
        { value: "dummy", text: "Using Dummy / Missing Photo" },
        { value: "real", text: "Has Real Uploaded Photo" },
        { value: "all", text: "All Products" }
      ]
    };
  },
  computed: {
    hasBulkFiles() {
      return (this.selectedFiles && this.selectedFiles.length > 0) || !!this.selectedArchive;
    },
    categoryOptions() {
      const opts = [{ value: "", text: "All Categories" }];
      (this.categories || []).forEach(c => {
        opts.push({ value: c.id, text: c.name });
      });
      return opts;
    }
  },
  created() {
    this.loadProducts(1);
  },
  methods: {
    makeToast(variant, msg, title) {
      this.$root.$bvToast.toast(msg, {
        title: title,
        variant: variant,
        solid: true
      });
    },
    onSearchInput() {
      clearTimeout(this.searchTimer);
      this.searchTimer = setTimeout(() => {
        this.loadProducts(1);
      }, 350);
    },
    loadProducts(page = 1) {
      this.loadingList = true;
      axios
        .get("products/bulk-images/list", {
          params: {
            page,
            per_page: this.meta.per_page,
            scope: this.filters.scope,
            category_id: this.filters.category_id || undefined,
            search: this.filters.search || undefined
          }
        })
        .then(res => {
          const data = res.data || {};
          this.items = data.items || [];
          this.meta = data.meta || this.meta;
          this.stats = data.stats || this.stats;
          this.categories = data.categories || [];
        })
        .catch(() => {
          this.makeToast("danger", "Failed to load product list.", "Error");
        })
        .finally(() => {
          this.loadingList = false;
        });
    },
    clearBulkSelection() {
      this.selectedFiles = [];
      this.selectedArchive = null;
      this.bulkResult = null;
    },
    submitBulkUpload() {
      if (!this.hasBulkFiles) return;

      const formData = new FormData();
      if (this.selectedFiles && this.selectedFiles.length) {
        this.selectedFiles.forEach(file => {
          formData.append("images[]", file);
        });
      }
      if (this.selectedArchive) {
        formData.append("archive", this.selectedArchive);
      }
      formData.append("overwrite_existing", this.overwriteExisting ? "1" : "0");

      this.bulkUploading = true;
      NProgress.start();
      axios
        .post("products/bulk-images/upload", formData, {
          headers: { "Content-Type": "multipart/form-data" }
        })
        .then(res => {
          this.bulkResult = res.data || null;
          this.makeToast("success", (res.data && res.data.message) || "Bulk upload complete.", "Success");
          this.selectedFiles = [];
          this.selectedArchive = null;
          this.loadProducts(this.meta.current_page);
        })
        .catch(err => {
          const msg =
            (err && err.response && err.response.data && err.response.data.message) ||
            "Bulk image upload failed.";
          this.makeToast("danger", msg, "Upload Failed");
        })
        .finally(() => {
          this.bulkUploading = false;
          NProgress.done();
        });
    },
    triggerSinglePicker(productId) {
      const ref = this.$refs["fileInput_" + productId];
      const input = Array.isArray(ref) ? ref[0] : ref;
      if (input) {
        input.value = "";
        input.click();
      }
    },
    onSingleFilePicked(event, item) {
      const file = event && event.target && event.target.files ? event.target.files[0] : null;
      if (!file) return;

      const formData = new FormData();
      formData.append("image", file);

      this.uploadingSingleId = item.id;
      NProgress.start();
      axios
        .post(`products/bulk-images/${item.id}/single`, formData, {
          headers: { "Content-Type": "multipart/form-data" }
        })
        .then(res => {
          const data = res.data || {};
          item.image = data.image;
          item.image_url = data.image_url + "?t=" + Date.now();
          if (item.is_dummy) {
            item.is_dummy = false;
            this.stats.real_images += 1;
            this.stats.dummy_images = Math.max(0, this.stats.dummy_images - 1);
          }
          this.makeToast("success", data.message || "Photo updated.", "Success");
        })
        .catch(err => {
          const msg =
            (err && err.response && err.response.data && err.response.data.message) ||
            "Failed to upload product photo.";
          this.makeToast("danger", msg, "Upload Failed");
        })
        .finally(() => {
          this.uploadingSingleId = null;
          NProgress.done();
        });
    }
  }
};
</script>
