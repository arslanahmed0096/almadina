<template>
  <div class="main-content">
    <breadcumb page="Product Price Tags" folder="Products" />

    <div v-if="isLoading" class="loading_page spinner spinner-primary mr-3"></div>

    <div v-else>
      <b-row>
        <!-- Left Column: Product Search & Selected List -->
        <b-col lg="7" md="12" class="mb-3">
          <b-card class="h-100">
            <div class="d-flex justify-content-between align-items-center flex-wrap mb-3">
              <h5 class="font-weight-bold mb-0">1. Select Products &amp; Prices</h5>
              <b-button
                v-if="selectedItems.length"
                size="sm"
                variant="outline-danger"
                @click="clearAll"
              >
                <lucide-icon name="trash-2" /> Clear List
              </b-button>
            </div>

            <!-- Default Price Source Selectors -->
            <b-row class="mb-3">
              <b-col md="6" class="mb-2">
                <b-form-group label="Default Original Price (Strikethrough)" class="mb-0">
                  <b-form-select
                    v-model="config.originalPriceSource"
                    :options="originalPriceOptions"
                    @change="onDefaultSourceChange('original')"
                  />
                </b-form-group>
              </b-col>
              <b-col md="6" class="mb-2">
                <b-form-group label="Default NOW Price (Main Highlight)" class="mb-0">
                  <b-form-select
                    v-model="config.nowPriceSource"
                    :options="priceSources"
                    @change="onDefaultSourceChange('now')"
                  />
                </b-form-group>
              </b-col>
            </b-row>

            <!-- Product Search -->
            <b-form-group label="Search Product by Alt Model, Code or Name" class="mb-3">
              <div class="position-relative">
                <b-input-group>
                  <b-input-group-prepend is-text style="background: #f8f9fc; border-color: #ced4da;">
                    <span v-if="searching" class="spinner-border spinner-border-sm text-primary"></span>
                    <lucide-icon v-else name="search" />
                  </b-input-group-prepend>
                  <b-form-input
                    v-model="searchQuery"
                    @input="onSearchInput"
                    @focus="showDropdown = searchResults.length > 0"
                    placeholder="Type alt model (e.g. SIG-S621W-AC), code, or product name..."
                    autocomplete="off"
                  />
                  <b-input-group-append v-if="searchQuery">
                    <b-button variant="outline-secondary" @click="clearSearch">
                      <lucide-icon name="x" />
                    </b-button>
                  </b-input-group-append>
                </b-input-group>

                <div
                  v-if="showDropdown && searchResults.length"
                  class="search-dropdown shadow-sm border rounded bg-white"
                >
                  <div
                    v-for="item in searchResults"
                    :key="item.key"
                    class="search-dropdown-item d-flex justify-content-between align-items-center"
                    @mousedown.prevent="addProduct(item)"
                  >
                    <div>
                      <div class="font-weight-bold text-primary">{{ item.alt_model_number || item.code }} <span class="small text-muted font-weight-normal">({{ item.code }})</span></div>
                      <div class="small text-muted">{{ item.name }}</div>
                    </div>
                    <div class="text-right small text-nowrap ml-2">
                      <div v-if="resolvePrice(item, config.originalPriceSource) > 0" class="text-muted">
                        Orig: Rs. {{ formatTagPrice(resolvePrice(item, config.originalPriceSource)) }}
                      </div>
                      <div class="font-weight-bold text-primary">
                        NOW: Rs. {{ formatTagPrice(resolvePrice(item, config.nowPriceSource)) }}
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </b-form-group>

            <!-- Selected Products Table -->
            <div class="table-responsive">
              <table class="table table-sm table-bordered mb-0">
                <thead style="background: #f1f5f9; color: #1f2937;">
                  <tr>
                    <th>Item Code / Model</th>
                    <th style="width: 195px;">Original Price</th>
                    <th style="width: 195px;">NOW Price</th>
                    <th style="width: 68px;">Qty</th>
                    <th style="width: 44px;"></th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(item, idx) in selectedItems" :key="item.key">
                    <td class="align-middle">
                      <div class="font-weight-bold text-primary">{{ item.alt_model_number || item.code }}</div>
                      <div class="small text-muted">{{ item.code }} · {{ item.name }}</div>
                    </td>
                    <td class="align-middle">
                      <b-form-select
                        size="sm"
                        class="mb-1"
                        v-model="item.originalSource"
                        :options="rowOriginalPriceOptions(item)"
                        @change="onRowSourceChange(item, 'original')"
                      />
                      <b-form-input
                        size="sm"
                        type="number"
                        min="0"
                        step="1"
                        :state="rowOriginalError(item) ? false : null"
                        :value="effectiveOriginalPrice(item)"
                        :disabled="item.originalSource === 'none'"
                        @input="val => setCustomPrice(item, 'customOriginal', val)"
                        placeholder="Auto"
                      />
                      <div v-if="rowOriginalError(item)" class="text-danger small mt-1" style="font-size: 11px;">
                        {{ rowOriginalError(item) }}
                      </div>
                    </td>
                    <td class="align-middle">
                      <b-form-select
                        size="sm"
                        class="mb-1"
                        v-model="item.nowSource"
                        :options="rowNowPriceOptions(item)"
                        @change="onRowSourceChange(item, 'now')"
                      />
                      <b-form-input
                        size="sm"
                        type="number"
                        min="0"
                        step="1"
                        :state="rowNowError(item) ? false : null"
                        :value="effectiveNowPrice(item)"
                        @input="val => setCustomPrice(item, 'customNow', val)"
                        placeholder="Auto"
                      />
                      <div v-if="rowNowError(item)" class="text-danger small mt-1" style="font-size: 11px;">
                        {{ rowNowError(item) }}
                      </div>
                    </td>
                    <td class="align-middle">
                      <b-form-input
                        size="sm"
                        type="number"
                        min="1"
                        max="200"
                        v-model.number="item.qty"
                      />
                    </td>
                    <td class="align-middle text-center">
                      <b-button
                        size="sm"
                        variant="outline-danger"
                        @click="removeProduct(idx)"
                        title="Remove"
                      >
                        <lucide-icon name="x" />
                      </b-button>
                    </td>
                  </tr>
                  <tr v-if="!selectedItems.length">
                    <td colspan="5" class="text-center text-muted py-4">
                      Search and add products above to generate price tags.
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </b-card>
        </b-col>

        <!-- Right Column: TSC TE244 Printer & Tag Style Settings -->
        <b-col lg="5" md="12" class="mb-3">
          <b-card class="h-100">
            <h5 class="font-weight-bold mb-3">2. TSC TE244 &amp; Tag Settings</h5>

            <b-form-group label="Print Mode (TSC TE244 203 DPI)">
              <b-form-select
                v-model="config.printMode"
                :options="printModeOptions"
                @change="savePrefs"
              />
              <small class="text-muted d-block mt-1">
                <span v-if="config.printMode === 'color'">Full red &amp; yellow design (best for color printers or preview).</span>
                <span v-else-if="config.printMode === 'thermal_bw'">High-contrast 203 DPI black &amp; white for plain white 4" TSC TE244 thermal rolls.</span>
                <span v-else>Prints ONLY dynamic black text (Item Code, Original Price &amp; NOW Price) onto pre-printed red/yellow sticker rolls.</span>
              </small>
            </b-form-group>

            <b-row>
              <b-col sm="6">
                <b-form-group label="Label Size Preset">
                  <b-form-select
                    v-model="config.sizePreset"
                    :options="sizePresetOptions"
                    @change="onSizePresetChange"
                  />
                </b-form-group>
              </b-col>
              <b-col sm="3">
                <b-form-group label="Width (mm)">
                  <b-form-input
                    type="number"
                    min="40"
                    max="104"
                    v-model.number="config.widthMm"
                    @change="savePrefs"
                  />
                </b-form-group>
              </b-col>
              <b-col sm="3">
                <b-form-group label="Height (mm)">
                  <b-form-input
                    type="number"
                    min="30"
                    max="150"
                    v-model.number="config.heightMm"
                    @change="savePrefs"
                  />
                </b-form-group>
              </b-col>
            </b-row>

            <b-row v-if="config.printMode === 'preprinted'">
              <b-col sm="6">
                <b-form-group label="Offset X (mm)">
                  <b-form-input type="number" step="0.5" v-model.number="config.offsetX" @change="savePrefs" />
                </b-form-group>
              </b-col>
              <b-col sm="6">
                <b-form-group label="Offset Y (mm)">
                  <b-form-input type="number" step="0.5" v-model.number="config.offsetY" @change="savePrefs" />
                </b-form-group>
              </b-col>
            </b-row>

            <b-form-group label="Branch / City" v-if="branches.length">
              <b-form-select
                v-model="selectedBranchId"
                :options="branchOptions"
                :disabled="branchLocked"
                @change="onBranchChange"
              />
              <small v-if="branchLocked" class="text-muted d-block mt-1">
                Locked to your assigned branch.
              </small>
            </b-form-group>

            <b-row>
              <b-col sm="6">
                <b-form-group label="Header Subtitle">
                  <b-form-input v-model="config.subtitle" :readonly="branchLocked" :disabled="branchLocked" @change="savePrefs" />
                </b-form-group>
              </b-col>
              <b-col sm="6">
                <b-form-group label="Store Title">
                  <b-form-input v-model="config.storeTitle" :readonly="branchLocked" :disabled="branchLocked" @change="savePrefs" />
                </b-form-group>
              </b-col>
            </b-row>

            <b-form-group label="Footer Text">
              <b-form-input v-model="config.footerText" :readonly="branchLocked" :disabled="branchLocked" @change="savePrefs" />
            </b-form-group>

            <b-form-group label="Tag Identifier Display">
              <b-form-select
                v-model="config.codeDisplay"
                :options="codeDisplayOptions"
                @change="savePrefs"
              />
            </b-form-group>

            <div class="d-flex flex-wrap mb-3" style="gap: 14px;">
              <b-form-checkbox v-model="config.showModelName" @change="savePrefs">
                Show Product Model / Name
              </b-form-checkbox>
              <b-form-checkbox v-model="config.hideOrigWhenNotHigher" @change="savePrefs">
                Hide Original if &le; NOW Price
              </b-form-checkbox>
            </div>

            <div class="d-flex flex-wrap" style="gap: 8px;">
              <b-button
                variant="primary"
                class="flex-grow-1"
                :disabled="!selectedItems.length || hasPriceValidationErrors"
                @click="printTags"
              >
                <lucide-icon name="printer" />
                Print {{ totalTagCount }} Tag{{ totalTagCount === 1 ? '' : 's' }} (TSC TE244)
              </b-button>
            </div>
            <div v-if="hasPriceValidationErrors" class="text-danger small mt-2">
              Fix highlighted row(s): Original Price must always be higher than NOW Price, and NOW Price must be greater than 0.
            </div>
          </b-card>
        </b-col>
      </b-row>

      <!-- Live Tag Preview -->
      <b-card class="mt-2">
        <div class="d-flex justify-content-between align-items-center flex-wrap mb-3">
          <h5 class="font-weight-bold mb-0">
            Live Tag Preview
            <span class="badge badge-info ml-2">{{ config.widthMm }}mm &times; {{ config.heightMm }}mm</span>
          </h5>
          <small class="text-muted">
            {{ selectedItems.length ? `Showing ${selectedItems.length} unique product(s) · ${totalTagCount} total tag(s) will print` : 'Sample preview shown below — add a product to preview real tags' }}
          </small>
        </div>

        <div class="tag-preview-grid">
          <div
            v-for="(tag, idx) in previewItems"
            :key="'prev-' + tag.key + '-' + idx"
            class="price-tag-card"
            :class="'mode-' + config.printMode"
            :style="tagBoxStyle"
          >
            <div class="pt-header" :class="{ 'pt-invisible': config.printMode === 'preprinted' }">
              <div class="pt-logo-wrap">
                <img :src="company.logo" alt="Logo" class="pt-logo" />
              </div>
              <div class="pt-brand-text">
                <div class="pt-subtitle" v-if="config.subtitle">{{ config.subtitle }}</div>
                <div class="pt-title">{{ config.storeTitle }}</div>
              </div>
            </div>

            <div class="pt-body" :style="preprintedOffsetStyle">
              <div class="pt-left">
                <div class="pt-code-pill">
                  <span class="pt-code-label">{{ tagCodeLabel }}</span>
                  <strong class="pt-code-value">{{ resolveTagCode(tag) }}</strong>
                </div>
                <div v-if="config.showModelName && tag.name" class="pt-model-name">
                  {{ tag.name }}
                </div>
                <div v-if="shouldShowOriginal(tag)" class="pt-orig-row">
                  <span class="pt-orig-label">Original Price:</span>
                  <span class="pt-orig-price">{{ formatTagPrice(tag.origPrice) }}</span>
                </div>
              </div>

              <div class="pt-right">
                <div class="pt-now-box">
                  <div class="pt-now-pill" :class="{ 'pt-invisible': config.printMode === 'preprinted' }">NOW</div>
                  <div class="pt-now-value">
                    <span class="pt-currency">Rs.</span>
                    <span class="pt-amount">{{ formatTagPrice(tag.nowPrice) }}</span>
                  </div>
                </div>
              </div>
            </div>

            <div class="pt-footer" :class="{ 'pt-invisible': config.printMode === 'preprinted' }">
              {{ config.footerText }}
            </div>
          </div>
        </div>
      </b-card>
    </div>
  </div>
</template>

<script>
const PREFS_KEY = "almadina_price_tags_prefs_v1";

export default {
  metaInfo: {
    title: "Product Price Tags"
  },
  data() {
    return {
      isLoading: true,
      searching: false,
      searchQuery: "",
      searchResults: [],
      showDropdown: false,
      searchTimer: null,
      company: {
        name: "AL-MADINA ELECTRONICS",
        phone: "0314-4901626",
        logo: "/images/logo-default.png"
      },
      branches: [],
      branchLocked: false,
      selectedBranchId: null,
      priceSources: [
        { value: "fix_price", label: "Regular Price", text: "Regular Price" },
        { value: "mrp_price", label: "MRP Price", text: "MRP Price" },
        { value: "company_rb_price", label: "Company RB Price", text: "Company RB Price" },
        { value: "price", label: "Al-Madina Price", text: "Al-Madina Price" },
        { value: "wholesale_price", label: "Wholesale Price", text: "Wholesale Price" },
        { value: "min_price", label: "Minimum Price", text: "Minimum Price" },
        { value: "invoice_print_price", label: "Invoice Print Price", text: "Invoice Print Price" }
      ],
      selectedItems: [],
      config: {
        originalPriceSource: "fix_price",
        nowPriceSource: "price",
        printMode: "color",
        sizePreset: "100x60",
        widthMm: 100,
        heightMm: 60,
        offsetX: 0,
        offsetY: 0,
        subtitle: "— Attock's No. 1 —",
        storeTitle: "AL-MADINA ELECTRONICS",
        footerText: "Largest Variety | Best Prices • Ph: 0314-4901626",
        codeDisplay: "alt_model",
        showModelName: false,
        hideOrigWhenNotHigher: true
      },
      codeDisplayOptions: [
        { value: "alt_model", text: "Alternative Model (Recommended — e.g. SIG-S621W-AC)" },
        { value: "code", text: "Internal Item Code (e.g. AME-AIR-260045)" }
      ],
      printModeOptions: [
        { value: "color", text: "Full Color Tag (Reference Design / Color Printer)" },
        { value: "thermal_bw", text: "TSC TE244 — Thermal B&W (Plain White Roll)" },
        { value: "preprinted", text: "TSC TE244 — Pre-Printed Roll (Dynamic Text Only)" }
      ],
      sizePresetOptions: [
        { value: "100x60", text: '100 × 60 mm (4" × 2.36" — Recommended)' },
        { value: "100x50", text: '100 × 50 mm (4" × 2")' },
        { value: "100x70", text: '100 × 70 mm (4" × 2.75")' },
        { value: "75x50", text: '75 × 50 mm (3" × 2")' },
        { value: "custom", text: "Custom Size (mm)" }
      ]
    };
  },
  computed: {
    branchOptions() {
      return this.branches.map(b => ({
        value: b.id,
        text: `${b.name} (${b.city})`
      }));
    },
    originalPriceOptions() {
      return [
        { value: "none", label: "None (Hide Original Price)", text: "None (Hide Original Price)" },
        ...this.priceSources.map(s => ({ value: s.value, text: s.label }))
      ];
    },
    totalTagCount() {
      return this.selectedItems.reduce((sum, item) => sum + Math.max(1, parseInt(item.qty, 10) || 1), 0);
    },
    hasPriceValidationErrors() {
      return this.selectedItems.some(item => !!this.rowNowError(item) || !!this.rowOriginalError(item));
    },
    tagBoxStyle() {
      return {
        width: `${this.config.widthMm}mm`,
        height: `${this.config.heightMm}mm`
      };
    },
    preprintedOffsetStyle() {
      if (this.config.printMode !== "preprinted") return {};
      return {
        transform: `translate(${Number(this.config.offsetX) || 0}mm, ${Number(this.config.offsetY) || 0}mm)`
      };
    },
    tagCodeLabel() {
      return this.config.codeDisplay === "code" ? "Item Code:" : "Model:";
    },
    previewItems() {
      if (!this.selectedItems.length) {
        return [
          {
            key: "sample",
            code: "AME-AIR-260045",
            alt_model_number: "SIG-S621W-AC",
            name: "SAMPLE PRODUCT MODEL",
            origPrice: 28750,
            nowPrice: 26900
          }
        ];
      }
      return this.selectedItems.map(item => ({
        key: item.key,
        code: item.code,
        alt_model_number: item.alt_model_number || item.code,
        name: item.name,
        originalSource: item.originalSource,
        origPrice: this.effectiveOriginalPrice(item),
        nowPrice: this.effectiveNowPrice(item)
      }));
    }
  },
  mounted() {
    this.loadPrefs();
    this.loadMeta();
  },
  beforeDestroy() {
    if (this.searchTimer) clearTimeout(this.searchTimer);
  },
  methods: {
    loadPrefs() {
      try {
        const saved = JSON.parse(localStorage.getItem(PREFS_KEY) || "null");
        if (saved && typeof saved === "object") {
          this.config = { ...this.config, ...saved };
        }
      } catch (e) {}
    },
    savePrefs() {
      try {
        localStorage.setItem(PREFS_KEY, JSON.stringify(this.config));
      } catch (e) {}
    },
    applyBranch(branchId, persist = true) {
      const branch = this.branches.find(b => Number(b.id) === Number(branchId));
      if (!branch) return;
      this.selectedBranchId = branch.id;
      this.config.branchId = branch.id;
      this.config.subtitle = branch.subtitle;
      if (branch.phone) {
        this.config.footerText = `Largest Variety | Best Prices • Ph: ${branch.phone}`;
      }
      if (persist) {
        this.savePrefs();
      }
    },
    onBranchChange(branchId) {
      if (this.branchLocked) return;
      this.applyBranch(branchId, true);
    },
    loadMeta() {
      axios
        .get("price-tags/meta")
        .then(res => {
          if (res.data.company) {
            this.company = res.data.company;
          }
          if (Array.isArray(res.data.price_sources) && res.data.price_sources.length) {
            this.priceSources = res.data.price_sources.map(s => ({
              value: s.value,
              text: s.label,
              label: s.label
            }));
          }
          this.branches = Array.isArray(res.data.branches) ? res.data.branches : [];
          this.branchLocked = !!res.data.branch_locked;
          if (this.branches.length) {
            if (this.branchLocked) {
              // Single-branch users are always locked to their assigned branch city & phone
              this.applyBranch(this.branches[0].id, false);
            } else {
              const savedMatch = this.branches.find(b => Number(b.id) === Number(this.config.branchId));
              const targetId = savedMatch ? savedMatch.id : (res.data.default_branch_id || this.branches[0].id);
              if (savedMatch) {
                this.selectedBranchId = savedMatch.id;
              } else {
                this.applyBranch(targetId, false);
              }
            }
          }
          this.isLoading = false;
        })
        .catch(() => {
          this.isLoading = false;
        });
    },
    onSizePresetChange(val) {
      const map = {
        "100x60": [100, 60],
        "100x50": [100, 50],
        "100x70": [100, 70],
        "75x50": [75, 50]
      };
      if (map[val]) {
        this.config.widthMm = map[val][0];
        this.config.heightMm = map[val][1];
      }
      this.savePrefs();
    },
    onSearchInput() {
      if (this.searchTimer) clearTimeout(this.searchTimer);
      const q = (this.searchQuery || "").trim();
      if (!q) {
        this.searchResults = [];
        this.showDropdown = false;
        return;
      }
      this.searchTimer = setTimeout(() => {
        this.searching = true;
        axios
          .get("price-tags/search", { params: { q } })
          .then(res => {
            this.searchResults = res.data.items || [];
            this.showDropdown = true;
            this.searching = false;
          })
          .catch(() => {
            this.searching = false;
          });
      }, 250);
    },
    clearSearch() {
      this.searchQuery = "";
      this.searchResults = [];
      this.showDropdown = false;
    },
    addProduct(item) {
      const existingIndex = this.selectedItems.findIndex(x => x.key === item.key);
      if (existingIndex !== -1) {
        const existing = this.selectedItems[existingIndex];
        existing.qty = (parseInt(existing.qty, 10) || 1) + 1;
        if (existingIndex > 0) {
          this.selectedItems.splice(existingIndex, 1);
          this.selectedItems.unshift(existing);
        }
      } else {
        const row = {
          ...item,
          qty: 1,
          originalSource: this.config.originalPriceSource,
          nowSource: this.config.nowPriceSource,
          customOriginal: null,
          customNow: null
        };
        this.ensureRowOriginalHigherThanNow(row);
        this.selectedItems.unshift(row);
      }
      this.clearSearch();
    },
    rowOriginalPriceOptions(item) {
      const nowVal = this.effectiveNowPrice(item);
      return [
        { value: "none", text: "None (Hide)" },
        ...this.priceSources.map(s => {
          const val = this.resolvePrice(item, s.value);
          return {
            value: s.value,
            text: `${s.label || s.text} (${this.formatTagPrice(val)})`,
            disabled: val <= 0 || val <= nowVal
          };
        })
      ];
    },
    rowNowPriceOptions(item) {
      return this.priceSources.map(s => {
        const val = this.resolvePrice(item, s.value);
        return {
          value: s.value,
          text: `${s.label || s.text} (${this.formatTagPrice(val)})`,
          disabled: val <= 0
        };
      });
    },
    ensureRowOriginalHigherThanNow(item) {
      // If selected NOW source is 0, pick first positive price source if available
      if (this.resolvePrice(item, item.nowSource) <= 0) {
        const validNow = this.priceSources.find(s => this.resolvePrice(item, s.value) > 0);
        if (validNow) {
          this.$set(item, "nowSource", validNow.value);
        }
      }
      if (item.originalSource === "none") return;
      const nowVal = this.effectiveNowPrice(item);
      const origVal = this.effectiveOriginalPrice(item);
      if (origVal <= 0 || origVal <= nowVal) {
        const higher = this.priceSources.find(s => this.resolvePrice(item, s.value) > nowVal);
        if (higher) {
          this.$set(item, "originalSource", higher.value);
          this.$set(item, "customOriginal", null);
        } else {
          this.$set(item, "originalSource", "none");
          this.$set(item, "customOriginal", null);
        }
      }
    },
    rowNowError(item) {
      const now = this.effectiveNowPrice(item);
      if (now <= 0) return "NOW Price must be > 0";
      return "";
    },
    rowOriginalError(item) {
      if (item.originalSource === "none") return "";
      const orig = this.effectiveOriginalPrice(item);
      const now = this.effectiveNowPrice(item);
      if (orig <= now) return "Must be higher than NOW Price";
      return "";
    },
    onDefaultSourceChange(kind) {
      this.savePrefs();
      this.selectedItems.forEach(item => {
        if (kind === "original") {
          this.$set(item, "originalSource", this.config.originalPriceSource);
          this.$set(item, "customOriginal", null);
        } else {
          this.$set(item, "nowSource", this.config.nowPriceSource);
          this.$set(item, "customNow", null);
        }
        this.ensureRowOriginalHigherThanNow(item);
      });
    },
    onRowSourceChange(item, kind) {
      if (kind === "original") {
        this.$set(item, "customOriginal", null);
      } else {
        this.$set(item, "customNow", null);
        this.ensureRowOriginalHigherThanNow(item);
      }
    },
    removeProduct(index) {
      this.selectedItems.splice(index, 1);
    },
    clearAll() {
      this.selectedItems = [];
    },
    resolvePrice(item, source) {
      if (!item || !source || source === "none") return 0;
      return Number((item.prices && item.prices[source]) || 0);
    },
    effectiveOriginalPrice(item) {
      const source = item.originalSource || this.config.originalPriceSource;
      if (source === "none") return 0;
      if (item.customOriginal !== null && item.customOriginal !== "") {
        return Number(item.customOriginal) || 0;
      }
      return this.resolvePrice(item, source);
    },
    effectiveNowPrice(item) {
      const source = item.nowSource || this.config.nowPriceSource;
      if (item.customNow !== null && item.customNow !== "") {
        return Number(item.customNow) || 0;
      }
      return this.resolvePrice(item, source);
    },
    setCustomPrice(item, field, val) {
      this.$set(item, field, val === "" ? null : Number(val));
    },
    shouldShowOriginal(tag) {
      const source = tag.originalSource !== undefined ? tag.originalSource : this.config.originalPriceSource;
      if (source === "none") return false;
      const orig = Number(tag.origPrice || 0);
      const now = Number(tag.nowPrice || 0);
      if (orig <= 0) return false;
      if (this.config.hideOrigWhenNotHigher && orig <= now) return false;
      return true;
    },
    resolveTagCode(tag) {
      if (this.config.codeDisplay === "code") {
        return tag.code || "";
      }
      return tag.alt_model_number || tag.code || "";
    },
    formatTagPrice(value) {
      const num = Math.round(Number(value || 0));
      return num.toLocaleString("en-US");
    },
    escapeHtml(str) {
      return String(str || "")
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;");
    },
    printTags() {
      if (!this.selectedItems.length || this.hasPriceValidationErrors) return;

      const tags = [];
      this.selectedItems.forEach(item => {
        const qty = Math.max(1, parseInt(item.qty, 10) || 1);
        const origPrice = this.effectiveOriginalPrice(item);
        const nowPrice = this.effectiveNowPrice(item);
        for (let i = 0; i < qty; i++) {
          tags.push({
            code: item.code,
            alt_model_number: item.alt_model_number || item.code,
            name: item.name,
            originalSource: item.originalSource,
            origPrice,
            nowPrice
          });
        }
      });

      const w = Number(this.config.widthMm) || 100;
      const h = Number(this.config.heightMm) || 60;
      const mode = this.config.printMode;
      const logoUrl = window.location.origin + this.company.logo;
      const offsetStyle =
        mode === "preprinted"
          ? `transform: translate(${Number(this.config.offsetX) || 0}mm, ${Number(this.config.offsetY) || 0}mm);`
          : "";

      const tagsHtml = tags
        .map(tag => {
          const showOrig = this.shouldShowOriginal(tag);
          return `
            <div class="price-tag-card mode-${mode}">
              <div class="pt-header ${mode === "preprinted" ? "pt-invisible" : ""}">
                <div class="pt-logo-wrap">
                  <img src="${this.escapeHtml(logoUrl)}" alt="Logo" class="pt-logo" />
                </div>
                <div class="pt-brand-text">
                  ${this.config.subtitle ? `<div class="pt-subtitle">${this.escapeHtml(this.config.subtitle)}</div>` : ""}
                  <div class="pt-title">${this.escapeHtml(this.config.storeTitle)}</div>
                </div>
              </div>
              <div class="pt-body" style="${offsetStyle}">
                <div class="pt-left">
                  <div class="pt-code-pill">
                    <span class="pt-code-label">${this.escapeHtml(this.tagCodeLabel)}</span>
                    <strong class="pt-code-value">${this.escapeHtml(this.resolveTagCode(tag))}</strong>
                  </div>
                  ${this.config.showModelName && tag.name ? `<div class="pt-model-name">${this.escapeHtml(tag.name)}</div>` : ""}
                  ${
                    showOrig
                      ? `<div class="pt-orig-row">
                          <span class="pt-orig-label">Original Price:</span>
                          <span class="pt-orig-price">${this.formatTagPrice(tag.origPrice)}</span>
                        </div>`
                      : ""
                  }
                </div>
                <div class="pt-right">
                  <div class="pt-now-box">
                    <div class="pt-now-pill ${mode === "preprinted" ? "pt-invisible" : ""}">NOW</div>
                    <div class="pt-now-value">
                      <span class="pt-currency">Rs.</span>
                      <span class="pt-amount">${this.formatTagPrice(tag.nowPrice)}</span>
                    </div>
                  </div>
                </div>
              </div>
              <div class="pt-footer ${mode === "preprinted" ? "pt-invisible" : ""}">
                ${this.escapeHtml(this.config.footerText)}
              </div>
            </div>
          `;
        })
        .join("");

      const printWindow = window.open("", "_blank", "width=900,height=700");
      if (!printWindow) {
        this.$bvToast.toast("Please allow pop-ups to print price tags.", {
          title: "Pop-up Blocked",
          variant: "warning",
          solid: true
        });
        return;
      }

      printWindow.document.open();
      printWindow.document.write(`<!doctype html>
<html>
<head>
  <meta charset="utf-8" />
  <title>Product Price Tags</title>
  <style>
    @page { size: ${w}mm ${h}mm; margin: 0; }
    * { box-sizing: border-box; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
    html, body { margin: 0; padding: 0; background: #fff; font-family: Arial, Helvetica, sans-serif; }
    .price-tag-card {
      width: ${w}mm;
      height: ${h}mm;
      border-radius: 3mm;
      border: 0.7mm solid #c81d25;
      background: #ffffff;
      display: flex;
      flex-direction: column;
      overflow: hidden;
      page-break-after: always;
      break-after: page;
    }
    .price-tag-card:last-child { page-break-after: auto; break-after: auto; }
    .pt-header {
      background: #c81d25;
      color: #ffffff;
      display: flex;
      align-items: center;
      padding: 2.2mm 3.5mm;
      gap: 3mm;
    }
    .pt-logo-wrap {
      width: 11mm;
      height: 11mm;
      border-radius: 50%;
      background: #fff;
      display: flex;
      align-items: center;
      justify-content: center;
      overflow: hidden;
      flex-shrink: 0;
    }
    .pt-logo { width: 100%; height: 100%; object-fit: contain; }
    .pt-brand-text { flex: 1; text-align: center; line-height: 1.15; }
    .pt-subtitle { font-size: 9pt; font-weight: 600; opacity: 0.95; }
    .pt-title { font-size: 14pt; font-weight: 900; letter-spacing: 0.4px; }
    .pt-body {
      flex: 1;
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 2.5mm 3.5mm;
      gap: 3mm;
    }
    .pt-left { flex: 1; min-width: 0; }
    .pt-code-pill {
      display: inline-block;
      background: #fef3c7;
      border-radius: 1.5mm;
      padding: 1.2mm 2.5mm;
      font-size: 9.5pt;
      color: #111;
      margin-bottom: 2.2mm;
    }
    .pt-model-name {
      font-size: 7.5pt;
      color: #333;
      margin-bottom: 1.5mm;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .pt-orig-row { font-size: 10.5pt; color: #222; white-space: nowrap; }
    .pt-orig-price {
      position: relative;
      display: inline-block;
      font-weight: 800;
      font-size: 12.5pt;
      margin-left: 1mm;
    }
    .pt-orig-price::after {
      content: "";
      position: absolute;
      left: -1mm;
      right: -1mm;
      top: 50%;
      height: 0.7mm;
      background: #dc2626;
      transform: rotate(-12deg);
    }
    .pt-right { flex-shrink: 0; }
    .pt-now-box {
      position: relative;
      background: #ffd60a;
      border-radius: 2.5mm;
      padding: 4.5mm 4mm 2.8mm;
      min-width: 39mm;
      text-align: center;
    }
    .pt-now-pill {
      position: absolute;
      top: -2.6mm;
      left: 50%;
      transform: translateX(-50%);
      background: #c81d25;
      color: #fff;
      font-weight: 900;
      font-size: 8.5pt;
      padding: 0.6mm 3.2mm;
      border-radius: 1.5mm;
      letter-spacing: 0.5px;
    }
    .pt-now-value { color: #000; font-weight: 900; line-height: 1; white-space: nowrap; }
    .pt-currency { font-size: 11pt; margin-right: 1mm; }
    .pt-amount { font-size: 20pt; }
    .pt-footer {
      border-top: 0.3mm solid #d1d5db;
      text-align: center;
      font-size: 8pt;
      font-weight: 600;
      color: #111;
      padding: 1.5mm 3mm;
    }
    .pt-invisible { visibility: hidden !important; }

    /* Thermal B&W 203 DPI high-contrast mode */
    .mode-thermal_bw { border-color: #000; }
    .mode-thermal_bw .pt-header { background: #000; color: #fff; }
    .mode-thermal_bw .pt-code-pill { background: #fff; border: 0.4mm solid #000; }
    .mode-thermal_bw .pt-orig-price::after { background: #000; height: 0.8mm; }
    .mode-thermal_bw .pt-now-box { background: #fff; border: 0.8mm solid #000; }
    .mode-thermal_bw .pt-now-pill { background: #000; color: #fff; }
    .mode-thermal_bw .pt-footer { border-top-color: #000; color: #000; }

    /* Pre-printed sticker roll mode */
    .mode-preprinted { border-color: transparent !important; background: transparent !important; }
    .mode-preprinted .pt-code-pill { background: transparent !important; padding-left: 0; }
    .mode-preprinted .pt-orig-price::after { background: #000; height: 0.8mm; }
    .mode-preprinted .pt-now-box { background: transparent !important; border: none !important; }
  </style>
</head>
<body>
  ${tagsHtml}
  <script>
    window.onload = function () {
      setTimeout(function () { window.focus(); window.print(); }, 250);
    };
  <\/script>
</body>
</html>`);
      printWindow.document.close();
    }
  }
};
</script>

<style scoped>
.search-dropdown {
  position: absolute;
  top: 100%;
  left: 0;
  right: 0;
  z-index: 50;
  max-height: 280px;
  overflow-y: auto;
}
.search-dropdown-item {
  padding: 8px 12px;
  cursor: pointer;
  border-bottom: 1px solid #f1f5f9;
}
.search-dropdown-item:hover {
  background: #f8f9fc;
}
.tag-preview-grid {
  display: flex;
  flex-wrap: wrap;
  gap: 16px;
  padding: 12px;
  background: #f1f5f9;
  border-radius: 8px;
}
.price-tag-card {
  border-radius: 3mm;
  border: 0.7mm solid #c81d25;
  background: #ffffff;
  display: flex;
  flex-direction: column;
  overflow: hidden;
  box-shadow: 0 3px 10px rgba(0, 0, 0, 0.12);
  font-family: Arial, Helvetica, sans-serif;
}
.pt-header {
  background: #c81d25;
  color: #ffffff;
  display: flex;
  align-items: center;
  padding: 2.2mm 3.5mm;
  gap: 3mm;
}
.pt-logo-wrap {
  width: 11mm;
  height: 11mm;
  border-radius: 50%;
  background: #fff;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  flex-shrink: 0;
}
.pt-logo {
  width: 100%;
  height: 100%;
  object-fit: contain;
}
.pt-brand-text {
  flex: 1;
  text-align: center;
  line-height: 1.15;
}
.pt-subtitle {
  font-size: 9pt;
  font-weight: 600;
}
.pt-title {
  font-size: 13.5pt;
  font-weight: 900;
  letter-spacing: 0.4px;
}
.pt-body {
  flex: 1;
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 2.5mm 3.5mm;
  gap: 3mm;
}
.pt-left {
  flex: 1;
  min-width: 0;
}
.pt-code-pill {
  display: inline-block;
  background: #fef3c7;
  border-radius: 1.5mm;
  padding: 1.2mm 2.5mm;
  font-size: 9.5pt;
  color: #111;
  margin-bottom: 2.2mm;
}
.pt-model-name {
  font-size: 7.5pt;
  color: #333;
  margin-bottom: 1.5mm;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.pt-orig-row {
  font-size: 10pt;
  color: #222;
  white-space: nowrap;
}
.pt-orig-price {
  position: relative;
  display: inline-block;
  font-weight: 800;
  font-size: 12pt;
  margin-left: 1mm;
}
.pt-orig-price::after {
  content: "";
  position: absolute;
  left: -1mm;
  right: -1mm;
  top: 50%;
  height: 0.7mm;
  background: #dc2626;
  transform: rotate(-12deg);
}
.pt-right {
  flex-shrink: 0;
}
.pt-now-box {
  position: relative;
  background: #ffd60a;
  border-radius: 2.5mm;
  padding: 4.5mm 4mm 2.8mm;
  min-width: 38mm;
  text-align: center;
}
.pt-now-pill {
  position: absolute;
  top: -2.6mm;
  left: 50%;
  transform: translateX(-50%);
  background: #c81d25;
  color: #fff;
  font-weight: 900;
  font-size: 8.5pt;
  padding: 0.6mm 3.2mm;
  border-radius: 1.5mm;
}
.pt-now-value {
  color: #000;
  font-weight: 900;
  line-height: 1;
  white-space: nowrap;
}
.pt-currency {
  font-size: 11pt;
  margin-right: 1mm;
}
.pt-amount {
  font-size: 19.5pt;
}
.pt-footer {
  border-top: 0.3mm solid #d1d5db;
  text-align: center;
  font-size: 8pt;
  font-weight: 600;
  color: #111;
  padding: 1.5mm 3mm;
}
.pt-invisible {
  visibility: hidden;
}

/* Thermal B&W preview */
.mode-thermal_bw {
  border-color: #000;
}
.mode-thermal_bw .pt-header {
  background: #000;
  color: #fff;
}
.mode-thermal_bw .pt-code-pill {
  background: #fff;
  border: 0.4mm solid #000;
}
.mode-thermal_bw .pt-orig-price::after {
  background: #000;
}
.mode-thermal_bw .pt-now-box {
  background: #fff;
  border: 0.8mm solid #000;
}
.mode-thermal_bw .pt-now-pill {
  background: #000;
  color: #fff;
}
.mode-thermal_bw .pt-footer {
  border-top-color: #000;
  color: #000;
}

/* Pre-printed preview (faint dashed guides on screen so user can see alignment) */
.mode-preprinted {
  border: 0.5mm dashed #94a3b8;
  background: #fff;
}
.mode-preprinted .pt-code-pill {
  background: transparent;
  padding-left: 0;
}
.mode-preprinted .pt-orig-price::after {
  background: #000;
}
.mode-preprinted .pt-now-box {
  background: transparent;
  border: 0.3mm dashed #cbd5e1;
}
</style>
