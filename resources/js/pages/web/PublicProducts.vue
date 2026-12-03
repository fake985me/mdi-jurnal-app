<template>
  <div class="public-products-page">
    <div class="page-header">
      <h1>{{ $t('nav.publicProducts') }}</h1>
      <div class="header-actions">
        <button @click="syncFromProducts" :disabled="syncingFromProducts" class="btn btn-primary" style="background: linear-gradient(135deg, #4f46e5, #7c3aed); border: none; color: white;">
          <i :class="['fas', syncingFromProducts ? 'fa-spinner fa-spin' : 'fa-sync-alt']"></i>
          {{ syncingFromProducts ? $t('ui.syncing') : $t('ui.syncFromProducts') }}
        </button>
        <button @click="exportAll" class="btn btn-secondary">
          <i class="fas fa-download"></i> {{ $t('ui.exportAll') }}
        </button>
        <button @click="exportTemplate" class="btn btn-secondary">
          <i class="fas fa-file-download"></i> Template
        </button>
        <button @click="triggerImport" class="btn btn-secondary">
          <i class="fas fa-upload"></i> {{ $t('ui.import') }}
        </button>
        <input 
          ref="fileInput" 
          type="file" 
          accept=".xlsx,.xls,.csv" 
          @change="handleFileImport" 
          style="display: none" 
        />
        <button @click="openCreateForm" class="btn btn-primary">
          <i class="fas fa-plus"></i> {{ $t('ui.addProduct') }}
        </button>
      </div>
    </div>

    <!-- Filters -->
    <div class="filters-section">
      <input
        v-model="filters.search"
        @input="fetchProducts"
        type="text"
        :placeholder="$t('sales.searchProducts')"
        class="search-input"
      />
      
      <select v-model="filters.category_id" @change="fetchProducts" class="filter-select">
        <option value="">{{ $t('ui.allCategories') }}</option>
        <option v-for="cat in categories" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
      </select>

      <select v-model="filters.brand" @change="fetchProducts" class="filter-select">
        <option value="">{{ $t('ui.allBrands') }}</option>
        <option v-for="brand in brands" :key="brand" :value="brand">{{ brand }}</option>
      </select>

      <select v-model="filters.is_active" @change="fetchProducts" class="filter-select">
        <option value="">{{ $t('sales.allStatus') }}</option>
        <option value="1">{{ $t('labels.active') }}</option>
        <option value="0">{{ $t('labels.inactive') }}</option>
      </select>
    </div>

    <!-- Products Table with ALL Database Specification Fields -->
    <div class="table-container" role="region" :aria-label="$t('nav.publicProducts')" tabindex="0">
      <table class="products-table data-table">
        <thead>
          <tr>
            <th class="sticky-col first-col">{{ $t('sales.actions') }}</th>
            <th class="sticky-col second-col">ID</th>
            <th>{{ $t('ui.module') }}</th>
            <th>{{ $t('labels.image') }}</th>
            <th>{{ $t('dashboard.sku') }}</th>
            <th>{{ $t('ui.heading') }}</th>
            <th>{{ $t('ui.subheading') }}</th>
            <th>{{ $t('dashboard.category') }}</th>
            <th>{{ $t('dashboard.subcategory') }}</th>
            <th>{{ $t('ui.brand') }}</th>
            <th>{{ $t('sales.stock') }}</th>
            <th>{{ $t('projectInvestment.description') }}</th>
            <!-- Specs 1-20 -->
            <th v-for="i in 20" :key="'h-spec' + i">{{ $t('ui.specification') }} {{ i }}</th>
            <!-- Features 1-20 -->
            <th v-for="i in 20" :key="'h-fitur' + i">{{ $t('labels.features') }} {{ i }}</th>
            <!-- Wireless -->
            <th>{{ $t('ui.wirelessStandard') }}</th>
            <th>{{ $t('ui.wirelessStream') }}</th>
            <th v-for="i in 5" :key="'h-ws' + i">{{ $t('ui.wirelessStream') }} {{ i }}</th>
            <!-- Controller / AP -->
            <th>{{ $t('ui.manageableAps') }}</th>
            <th>{{ $t('ui.apNumber') }}</th>
            <th>{{ $t('ui.numberOfClients') }}</th>
            <th>{{ $t('ui.capacity') }}</th>
            <th>{{ $t('ui.ipRating') }}</th>
            <!-- Switch -->
            <th>{{ $t('ui.switchingCapacity') }}</th>
            <th>Throughput</th>
            <!-- Memory -->
            <th>{{ $t('ui.flashMemory') }}</th>
            <th>{{ $t('ui.sdramMemory') }}</th>
            <!-- Interfaces -->
            <th>{{ $t('ui.interfaceMain') }}</th>
            <th v-for="i in 5" :key="'h-if' + i">{{ $t('ui.interface') }} {{ i }}</th>
            <th>{{ $t('ui.antenna') }}</th>
            <th>CU</th>
            <th v-for="i in 5" :key="'h-cu' + i">CU {{ i }}</th>
            <th v-for="i in 5" :key="'h-addif' + i">{{ $t('ui.additionalInterface') }} {{ i }}</th>
            <!-- Network -->
            <th>{{ $t('ui.macAddress') }}</th>
            <th>{{ $t('ui.routingTable') }}</th>
            <!-- Environment -->
            <th>{{ $t('ui.dustAndWaterproof') }}</th>
            <th>{{ $t('ui.noise') }}</th>
            <th>MTBF</th>
            <th>{{ $t('ui.operatingTemp') }}</th>
            <th>{{ $t('ui.storageTemp') }}</th>
            <th>{{ $t('ui.operatingHumidity') }}</th>
            <!-- Power -->
            <th v-for="i in 5" :key="'h-pwr' + i">{{ $t('ui.power') }} {{ i }}</th>
            <th>{{ $t('ui.powerConsumption') }}</th>
            <th>{{ $t('ui.powerConsumptionWithPoe') }}</th>
            <th>{{ $t('ui.powerConsumptionExclPoe') }}</th>
            <th>{{ $t('ui.poeBudget') }}</th>
            <!-- Dimensions & Diagrams -->
            <th>{{ $t('ui.dimensions') }}</th>
            <th>Diagram</th>
            <th>{{ $t('ui.networkDiagram') }}</th>
            <th>{{ $t('projectInvestment.materials.status') }}</th>
            <th>{{ $t('ui.displayOrder') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="product in products.data" :key="product.id">
            <!-- Actions -->
            <td class="sticky-col first-col">
              <div class="actions">
                <button @click="toggleActive(product)" class="btn-icon" :aria-label="product.is_active ? $t('ui.deactivate') : $t('ui.activate')" :title="product.is_active ? $t('ui.deactivate') : $t('ui.activate')">
                  <i :class="['fas', product.is_active ? 'fa-eye-slash' : 'fa-eye']"></i>
                </button>
                <button @click="editProduct(product)" class="btn-icon" :aria-label="$t('common.edit')" :title="$t('common.edit')">
                  <i class="fas fa-edit"></i>
                </button>
                <button @click="deleteProduct(product)" class="btn-icon btn-danger" :aria-label="$t('common.delete')" :title="$t('common.delete')">
                  <i class="fas fa-trash"></i>
                </button>
              </div>
            </td>
            <!-- ID -->
            <td class="sticky-col second-col font-mono font-bold">{{ product.id }}</td>
            <td>{{ product.module || '-' }}</td>
            <!-- Image -->
            <td>
              <img v-if="product.image" :src="product.image" :alt="product.title" class="product-image" @error="(e) => e.target.style.display = 'none'" />
              <span v-else class="no-image">{{ $t('ui.noImage') }}</span>
            </td>
            <!-- SKU -->
            <td class="font-mono">{{ product.sku || '-' }}</td>
            <!-- Title -->
            <td class="font-semibold">{{ product.title }}</td>
            <!-- Subtitle -->
            <td>{{ product.subtitle || '-' }}</td>
            <!-- Category -->
            <td>
              <template v-if="product.category_pairs && product.category_pairs.length > 0">
                <span v-for="(pair, idx) in product.category_pairs" :key="idx" class="category-tag">
                  {{ pair.category_name }}
                </span>
              </template>
              <span v-else>{{ product.category || '-' }}</span>
            </td>
            <!-- Subcategory -->
            <td>
              <template v-if="product.category_pairs && product.category_pairs.length > 0">
                <span v-for="(pair, idx) in product.category_pairs" :key="idx" class="category-tag">
                  {{ pair.sub_category_name || '-' }}
                </span>
              </template>
              <span v-else>{{ product.sub_category || '-' }}</span>
            </td>
            <!-- Brand -->
            <td>{{ product.brand || '-' }}</td>
            <!-- Stock -->
            <td>
              <span class="stock-badge">{{ product.stock ?? 0 }}</span>
            </td>
            <!-- Descriptions -->
            <td class="cell-truncate" :title="product.descriptions">{{ product.descriptions || '-' }}</td>
            <!-- Specs 1-20 -->
            <td v-for="i in 20" :key="'c-spec' + i" class="cell-truncate" :title="product['spec' + i]">{{ product['spec' + i] || '-' }}</td>
            <!-- Features 1-20 -->
            <td v-for="i in 20" :key="'c-fitur' + i" class="cell-truncate" :title="product['fitur' + i]">{{ product['fitur' + i] || '-' }}</td>
            <!-- Wireless -->
            <td>{{ product.wireless_standard || product.wirelessStandard || '-' }}</td>
            <td>{{ product.wireless_stream || product.wirelessStream || '-' }}</td>
            <td v-for="i in 5" :key="'c-ws' + i">{{ product['wireless_stream' + i] || product['wirelessStream' + i] || '-' }}</td>
            <!-- Controller / AP -->
            <td>{{ product.manageable_aps || product.manageableAps || '-' }}</td>
            <td>{{ product.ap_number || product.APnumber || '-' }}</td>
            <td>{{ product.number_of_clients || product.numberOfClients || '-' }}</td>
            <td>{{ product.capacity || '-' }}</td>
            <td>{{ product.ip_rating || product.iprating || '-' }}</td>
            <!-- Switch -->
            <td>{{ product.switching || '-' }}</td>
            <td>{{ product.throughput || '-' }}</td>
            <!-- Memory -->
            <td>{{ product.flash_memory || product.flashmemory || '-' }}</td>
            <td>{{ product.sdram_memory || product.sdrammemory || '-' }}</td>
            <!-- Interface -->
            <td>{{ product.interface_main || product.Interface || '-' }}</td>
            <td v-for="i in 5" :key="'c-if' + i">{{ product['interface' + i] || product['Interface' + i] || '-' }}</td>
            <td>{{ product.antena || product.antenna || '-' }}</td>
            <td>{{ product.cu || '-' }}</td>
            <td v-for="i in 5" :key="'c-cu' + i">{{ product['cu' + i] || '-' }}</td>
            <td v-for="i in 5" :key="'c-addif' + i">{{ product['additional_interface' + i] || product['aditionalinterface' + i] || '-' }}</td>
            <!-- Network -->
            <td>{{ product.mac_address || product.macaddress || '-' }}</td>
            <td>{{ product.routing_table || product.routingtable || '-' }}</td>
            <!-- Environment -->
            <td>{{ product.dustproof_waterproof || product.dustproofwaterproof || '-' }}</td>
            <td>{{ product.noise || '-' }}</td>
            <td>{{ product.mtbf || '-' }}</td>
            <td>{{ product.operating_temperature || product.operatingtemperature || '-' }}</td>
            <td>{{ product.storage_temperature || product.storagetemperature || '-' }}</td>
            <td>{{ product.operating_humidity || product.operatinghumidity || '-' }}</td>
            <!-- Power -->
            <td v-for="i in 5" :key="'c-pwr' + i">{{ product['power' + i] || '-' }}</td>
            <td>{{ product.power_consumptions || product.powercomsumptions || '-' }}</td>
            <td>{{ product.power_consumption_with_poe || product[$t('ui.powerConsumptionWithPoe')] || '-' }}</td>
            <td>{{ product.power_consumption_excluding_poe || product[$t('ui.powerConsumptionExclPoe')] || '-' }}</td>
            <td>{{ product.poe_budget || product.PoEBudget || '-' }}</td>
            <!-- Dimensions & Diagrams -->
            <td>{{ product.dimensions || '-' }}</td>
            <td>{{ product.diagram || '-' }}</td>
            <td>{{ product.network_diagram || product.networkDIagram || '-' }}</td>
            <!-- Status -->
            <td>
              <span :class="['status-badge', product.is_active ? 'active' : 'inactive']">
                {{ product.is_active ? $t('labels.active') : $t('labels.inactive') }}
              </span>
            </td>
            <!-- Sort Order -->
            <td>{{ product.sort_order ?? 0 }}</td>
          </tr>
          <tr v-if="loading">
            <td colspan="100" class="text-center">{{ $t('common.loading') }}</td>
          </tr>
          <tr v-if="!loading && products.data?.length === 0">
            <td colspan="100" class="text-center">{{ $t('ui.noProductsFound') }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- Pagination -->
    <div v-if="products.last_page > 1" class="pagination">
      <button @click="changePage(products.current_page - 1)" :disabled="products.current_page === 1" class="btn">
        {{ $t('sales.previous') }}
      </button>
      <span class="page-info">{{ $t('nav.pages') }} {{ products.current_page }} {{ $t('sales.of') }} {{ products.last_page }}</span>
      <button @click="changePage(products.current_page + 1)" :disabled="products.current_page === products.last_page" class="btn">
        {{ $t('sales.next') }}
      </button>
    </div>

    <!-- Product Form Modal -->
    <div v-if="showForm" class="modal" @click.self="closeForm">
      <div class="modal-content large">
        <div class="modal-header">
          <h2>{{ isEditing ? $t('ui.editProduct') : $t('ui.createProduct') }}</h2>
          <button @click="closeForm" class="btn-close">&times;</button>
        </div>
        <div class="modal-body">
          <form @submit.prevent="saveProduct">
            <div class="form-grid">
              <!-- Basic Info -->
              <div class="form-group col-span-2">
                <label>{{ $t('ui.title') }}</label>
                <input v-model="form.title" type="text" required class="form-input" />
              </div>

              <div class="form-group">
                <label>{{ $t('ui.subheading') }}</label>
                <input v-model="form.subtitle" type="text" class="form-input" />
              </div>

              <div class="form-group">
                <label>{{ $t('dashboard.sku') }}</label>
                <input v-model="form.sku" type="text" class="form-input" />
              </div>

              <div class="form-group">
                <label>{{ $t('dashboard.category') }}</label>
                <input v-model="form.category" type="text" class="form-input" />
              </div>

              <div class="form-group">
                <label>{{ $t('dashboard.subcategory') }}</label>
                <input v-model="form.sub_category" type="text" class="form-input" />
              </div>

              <div class="form-group">
                <label>{{ $t('ui.brand') }}</label>
                <input v-model="form.brand" type="text" class="form-input" />
              </div>

              <div class="form-group">
                <label>{{ $t('ui.module') }}</label>
                <input v-model="form.module" type="text" class="form-input" />
              </div>

              <!-- Categories Section -->
              <div class="form-section col-span-2">
                <div class="section-header">
                  <h3>{{ $t('ui.categoriesSubcategories') }}</h3>
                  <button type="button" @click="addCategoryPair" class="btn btn-sm btn-primary">
                    {{ $t('ui.addCategory') }}
                  </button>
                </div>
                
                <div v-if="form.categories.length === 0" class="no-categories">
                  {{ $t('ui.noCategoriesAddedClickAddCategoryToAddOne2') }}
                </div>

                <div class="category-pairs">
                  <div v-for="(catPair, index) in form.categories" :key="index" class="category-pair-row">
                    <div class="form-group">
                      <label>{{ $t('dashboard.category') }}</label>
                      <select v-model="catPair.category_id" @change="onCategoryChange(index)" class="form-input">
                        <option value="">{{ $t('ui.selectCategory') }}</option>
                        <option v-for="cat in categoriesList" :key="cat.id" :value="cat.id">
                          {{ cat.name }}
                        </option>
                      </select>
                    </div>
                    <div class="form-group">
                      <label>{{ $t('dashboard.subcategory') }}</label>
                      <select v-model="catPair.sub_category_id" class="form-input" :disabled="!catPair.category_id">
                        <option value="">{{ $t('ui.selectSubcategory') }}</option>
                        <option v-for="sub in getSubcategoriesForCategory(catPair.category_id)" 
                            :key="sub.id" :value="sub.id">
                          {{ sub.name }}
                        </option>
                      </select>
                    </div>
                    <button type="button" @click="removeCategoryPair(index)" class="btn-icon btn-danger">
                      <i class="fas fa-times"></i>
                    </button>
                  </div>
                </div>
              </div>

              <div class="form-group col-span-2">
                <label>{{ $t('ui.imageUrl') }}</label>
                <input v-model="form.image" type="url" class="form-input" />
              </div>

              <div class="form-group col-span-2">
                <label>{{ $t('projectInvestment.description') }}</label>
                <textarea v-model="form.descriptions" rows="4" class="form-input"></textarea>
              </div>

              <!-- Specifications -->
              <div class="form-section col-span-2">
                <h3>{{ $t('ui.specification') }}</h3>
                <div class="form-grid">
                  <div v-for="i in 7" :key="'spec' + i" class="form-group">
                    <label>{{ $t('ui.specification') }} {{ i }}</label>
                    <input v-model="form['spec' + i]" type="text" class="form-input" />
                  </div>
                </div>
              </div>

              <!-- Features -->
              <div class="form-section col-span-2">
                <h3>{{ $t('labels.features') }}</h3>
                <div class="form-grid">
                  <div v-for="i in 15" :key="'fitur' + i" class="form-group">
                    <label>{{ $t('labels.features') }} {{ i }}</label>
                    <input v-model="form['fitur' + i]" type="text" class="form-input" />
                  </div>
                </div>
              </div>

              <!-- Product Specifications -->
              <div class="form-section col-span-2">
                <h3>{{ $t('ui.productSpecifications') }}</h3>
                <div class="form-grid">
                  <!-- Wireless Specs -->
                  <div class="form-group">
                    <label>{{ $t('ui.wirelessStandard') }}</label>
                    <input v-model="form.wirelessStandard" type="text" class="form-input" :placeholder="$t('ui.eG80211ax')" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.wirelessStream') }}</label>
                    <input v-model="form.wirelessStream" type="text" class="form-input" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.wirelessStream1') }}</label>
                    <input v-model="form.wirelessStream1" type="text" class="form-input" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.wirelessStream2') }}</label>
                    <input v-model="form.wirelessStream2" type="text" class="form-input" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.wirelessStream3') }}</label>
                    <input v-model="form.wirelessStream3" type="text" class="form-input" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.wirelessStream4') }}</label>
                    <input v-model="form.wirelessStream4" type="text" class="form-input" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.wirelessStream5') }}</label>
                    <input v-model="form.wirelessStream5" type="text" class="form-input" />
                  </div>

                  <!-- Controller Specs -->
                  <div class="form-group">
                    <label>{{ $t('ui.manageableAps') }}</label>
                    <input v-model="form.manageableAps" type="text" class="form-input" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.apNumber') }}</label>
                    <input v-model="form.APnumber" type="text" class="form-input" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.numberOfClients') }}</label>
                    <input v-model="form.numberOfClients" type="text" class="form-input" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.capacity') }}</label>
                    <input v-model="form.capacity" type="text" class="form-input" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.ipRating') }}</label>
                    <input v-model="form.iprating" type="text" class="form-input" :placeholder="$t('ui.eGIp67')" />
                  </div>

                  <!-- Switch Specs -->
                  <div class="form-group">
                    <label>{{ $t('ui.switchingCapacity') }}</label>
                    <input v-model="form.switching" type="text" class="form-input" :placeholder="$t('ui.eG10Gbps')" />
                  </div>
                  <div class="form-group">
                    <label>Throughput</label>
                    <input v-model="form.throughput" type="text" class="form-input" />
                  </div>

                  <!-- Memory Specs -->
                  <div class="form-group">
                    <label>{{ $t('ui.flashMemory') }}</label>
                    <input v-model="form.flashmemory" type="text" class="form-input" :placeholder="$t('ui.eG128mb')" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.sdramMemory') }}</label>
                    <input v-model="form.sdrammemory" type="text" class="form-input" :placeholder="$t('ui.eG256mb')" />
                  </div>

                  <!-- Interface Specs -->
                  <div class="form-group">
                    <label>{{ $t('ui.interface') }}</label>
                    <input v-model="form.Interface" type="text" class="form-input" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.interface1') }}</label>
                    <input v-model="form.Interface1" type="text" class="form-input" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.interface2') }}</label>
                    <input v-model="form.Interface2" type="text" class="form-input" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.interface3') }}</label>
                    <input v-model="form.Interface3" type="text" class="form-input" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.interface4') }}</label>
                    <input v-model="form.Interface4" type="text" class="form-input" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.interface5') }}</label>
                    <input v-model="form.Interface5" type="text" class="form-input" />
                  </div>

                  <!-- Antenna -->
                  <div class="form-group">
                    <label>{{ $t('ui.antenna') }}</label>
                    <input v-model="form.antena" type="text" class="form-input" />
                  </div>

                  <!-- Control Unit -->
                  <div class="form-group">
                    <label>{{ $t('ui.controlUnit') }}</label>
                    <input v-model="form.cu" type="text" class="form-input" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.controlUnit1') }}</label>
                    <input v-model="form.cu1" type="text" class="form-input" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.controlUnit2') }}</label>
                    <input v-model="form.cu2" type="text" class="form-input" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.controlUnit3') }}</label>
                    <input v-model="form.cu3" type="text" class="form-input" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.controlUnit4') }}</label>
                    <input v-model="form.cu4" type="text" class="form-input" />
                  </div>

                  <!-- Additional Interface -->
                  <div class="form-group">
                    <label>{{ $t('ui.additionalInterface1') }}</label>
                    <input v-model="form.aditionalinterface1" type="text" class="form-input" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.additionalInterface2') }}</label>
                    <input v-model="form.aditionalinterface2" type="text" class="form-input" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.additionalInterface3') }}</label>
                    <input v-model="form.aditionalinterface3" type="text" class="form-input" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.additionalInterface4') }}</label>
                    <input v-model="form.aditionalinterface4" type="text" class="form-input" />
                  </div>

                  <!-- Network Specs -->
                  <div class="form-group">
                    <label>{{ $t('ui.macAddress') }}</label>
                    <input v-model="form.macaddress" type="text" class="form-input" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.routingTable') }}</label>
                    <input v-model="form.routingtable" type="text" class="form-input" />
                  </div>

                  <!-- Environmental Specs -->
                  <div class="form-group">
                    <label>{{ $t('ui.dustAndWaterproof') }}</label>
                    <input v-model="form.dustproofwaterproof" type="text" class="form-input" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.noise') }}</label>
                    <input v-model="form.noise" type="text" class="form-input" :placeholder="$t('ui.eG30db')" />
                  </div>
                  <div class="form-group">
                    <label>MTBF</label>
                    <input v-model="form.mtbf" type="text" class="form-input" :placeholder="$t('ui.meanTimeBetweenFailures')" />
                  </div>

                  <!-- Temperature & Humidity -->
                  <div class="form-group">
                    <label>{{ $t('ui.operatingTemp') }}</label>
                    <input v-model="form.operatingtemperature" type="text" class="form-input" :placeholder="$t('ui.eG0CTo40C')" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.storageTemp') }}</label>
                    <input v-model="form.storagetemperature" type="text" class="form-input" :placeholder="$t('ui.eG20CTo70C')" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.operatingHumidity') }}</label>
                    <input v-model="form.operatinghumidity" type="text" class="form-input" :placeholder="$t('ui.eG10To90')" />
                  </div>

                  <!-- Power Specs -->
                  <div class="form-group">
                    <label>{{ $t('ui.power1') }}</label>
                    <input v-model="form.power1" type="text" class="form-input" :placeholder="$t('ui.eGDc12v')" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.power2') }}</label>
                    <input v-model="form.power2" type="text" class="form-input" :placeholder="$t('ui.eGPoe8023af')" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.power3') }}</label>
                    <input v-model="form.power3" type="text" class="form-input" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.powerConsumption') }}</label>
                    <input v-model="form.powercomsumptions" type="text" class="form-input" :placeholder="$t('ui.eGMax25w')" />
                  </div>

                  <!-- Physical Specs -->
                  <div class="form-group col-span-2">
                    <label>{{ $t('ui.dimensions') }}</label>
                    <input v-model="form.dimensions" type="text" class="form-input" :placeholder="$t('ui.eG440X220X44mm')" />
                  </div>

                  <!-- Diagram -->
                  <div class="form-group">
                    <label>Diagram</label>
                    <input v-model="form.diagram" type="text" class="form-input" :placeholder="$t('ui.diagramFilenameWithoutExtension')" />
                  </div>
                  <div class="form-group">
                    <label>{{ $t('ui.networkDiagram') }}</label>
                    <input v-model="form.networkDIagram" type="text" class="form-input" :placeholder="$t('ui.eGGponXgsponSwitch')" />
                  </div>
                </div>
              </div>

              <!-- Visibility & Sort -->
              <div class="form-group">
                <label>
                  <input v-model="form.is_active" type="checkbox" />
                  {{ $t('labels.active') }}
                </label>
              </div>

              <div class="form-group">
                <label>{{ $t('ui.displayOrder') }}</label>
                <input v-model.number="form.sort_order" type="number" class="form-input" />
              </div>
            </div>

            <div class="form-actions">
              <button type="button" @click="closeForm" class="btn">{{ $t('common.cancel') }}</button>
              <button type="submit" class="btn btn-primary" :disabled="saving">
                {{ saving ? $t('sales.saving') : $t('common.save') }}
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { uiText } from '../../utils/uiText';

import { ref, reactive, onMounted } from 'vue';
import api from '../../services/api';

const products = ref({ data: [], last_page: 1, current_page: 1 });
const categories = ref([]);
const categoriesList = ref([]);
const brands = ref([]);
const loading = ref(false);
const showForm = ref(false);
const isEditing = ref(false);
const saving = ref(false);

const filters = reactive({
  search: '',
  category_id: '',
  brand: '',
  is_active: ''
});

const form = reactive({
  title: '',
  subtitle: '',
  sku: '',
  module: '',
  slug: '',
  image: '',
  category: '',
  sub_category: '',
  brand: '',
  descriptions: '',
  is_active: true,
  sort_order: 0,
  categories: [], // Array of {category_id, sub_category_id}
  // Wireless specs
  wirelessStandard: '',
  wirelessStream: '',
  wirelessStream1: '',
  wirelessStream2: '',
  wirelessStream3: '',
  wirelessStream4: '',
  wirelessStream5: '',
  // Controller specs
  manageableAps: '',
  APnumber: '',
  numberOfClients: '',
  capacity: '',
  iprating: '',
  // Switch specs
  switching: '',
  throughput: '',
  // Memory specs
  flashmemory: '',
  sdrammemory: '',
  // Interface specs
  Interface: '',
  Interface1: '',
  Interface2: '',
  Interface3: '',
  Interface4: '',
  Interface5: '',
  // Antenna
  antena: '',
  // Control Unit
  cu: '',
  cu1: '',
  cu2: '',
  cu3: '',
  cu4: '',
  // Additional Interface
  aditionalinterface1: '',
  aditionalinterface2: '',
  aditionalinterface3: '',
  aditionalinterface4: '',
  // Network specs
  macaddress: '',
  routingtable: '',
  // Environmental specs
  dustproofwaterproof: '',
  noise: '',
  mtbf: '',
  // Temperature & Humidity
  operatingtemperature: '',
  storagetemperature: '',
  operatinghumidity: '',
  // Power specs
  power1: '',
  power2: '',
  power3: '',
  powercomsumptions: '',
  // Physical specs
  dimensions: '',
  // Diagram
  diagram: '',
  networkDIagram: ''
});

// Category handling functions
function addCategoryPair() {
  form.categories.push({
    category_id: '',
    sub_category_id: ''
  });
}

function removeCategoryPair(index) {
  form.categories.splice(index, 1);
}

function onCategoryChange(index) {
  // Reset subcategory when category changes
  form.categories[index].sub_category_id = '';
}

function getSubcategoriesForCategory(categoryId) {
  if (!categoryId) return [];
  const category = categoriesList.value.find(c => c.id === categoryId);
  return category?.sub_categories || [];
}

// Initialize specs and features
for (let i = 1; i <= 20; i++) form[`spec${i}`] = '';
for (let i = 1; i <= 20; i++) form[`fitur${i}`] = '';

const syncingFromProducts = ref(false);

async function syncFromProducts() {
  if (!confirm('Sinkronkan semua data dari Produk (/dashboard/products) ke Produk Publik?')) return;
  syncingFromProducts.value = true;
  try {
    const res = await api.post('/public-products/sync-from-products');
    alert(res.data.message || uiText("Data berhasil disinkronkan dari Produk."));
    await fetchProducts(products.value.current_page || 1);
  } catch (err) {
    console.error('Failed to sync from products:', err);
    alert(err.response?.data?.message || uiText("Gagal melakukan sinkronisasi dari Produk"));
  } finally {
    syncingFromProducts.value = false;
  }
}

onMounted(() => {
  fetchProducts();
  fetchCategories();
  fetchBrands();
});

async function fetchProducts(page = 1) {
  loading.value = true;
  try {
    const params = { page, ...filters };
    console.log('[DEBUG] Fetching products with params:', params);
    const response = await api.get('/public-products', { params });
    console.log('[DEBUG] API Response:', response);
    console.log('[DEBUG] Response data:', response.data);
    console.log('[DEBUG] Response data.data:', response.data.data);
    console.log('[DEBUG] Response data.total:', response.data.total);
    products.value = response.data;
    console.log('[DEBUG] products.value set to:', products.value);
  } catch (error) {
    console.error('Error fetching products:', error);
    console.error('Error response:', error.response);
    alert(uiText("Gagal memuat produk"));
  } finally {
    loading.value = false;
  }
}

async function fetchCategories() {
  try {
    const response = await api.get('/public-products/filters/categories');
    // New structure returns { categories: [...], legacy_categories: [...] }
    categoriesList.value = response.data.categories || [];
    categories.value = response.data.categories || [];
  } catch (error) {
    console.error('Error fetching categories:', error);
  }
}

async function fetchBrands() {
  try {
    const response = await api.get('/public-products/filters/brands');
    brands.value = response.data;
  } catch (error) {
    console.error('Error fetching brands:', error);
  }
}

function changePage(page) {
  fetchProducts(page);
}

function openCreateForm() {
  isEditing.value = false;
  resetForm();
  showForm.value = true;
}

function editProduct(product) {
  isEditing.value = true;
  
  // Convert category_pairs to form.categories format
  const categoryPairs = product.category_pairs || [];
  const formCategories = categoryPairs.map(pair => ({
    category_id: pair.category_id || '',
    sub_category_id: pair.sub_category_id || ''
  }));
  
  Object.assign(form, product);
  form.categories = formCategories.length > 0 ? formCategories : [];
  
  showForm.value = true;
}

function closeForm() {
  showForm.value = false;
  resetForm();
}

function resetForm() {
  form.id = null;
  form.title = '';
  form.subtitle = '';
  form.sku = '';
  form.module = '';
  form.slug = '';
  form.image = '';
  form.category = '';
  form.sub_category = '';
  form.brand = '';
  form.descriptions = '';
  form.is_active = true;
  form.sort_order = 0;
  form.categories = []; // Reset categories array
  // Reset wireless specs
  form.wirelessStandard = '';
  form.wirelessStream = '';
  form.wirelessStream1 = '';
  form.wirelessStream2 = '';
  form.wirelessStream3 = '';
  form.wirelessStream4 = '';
  form.wirelessStream5 = '';
  // Reset controller specs
  form.manageableAps = '';
  form.APnumber = '';
  form.numberOfClients = '';
  form.capacity = '';
  form.iprating = '';
  // Reset switch specs
  form.switching = '';
  form.throughput = '';
  // Reset memory specs
  form.flashmemory = '';
  form.sdrammemory = '';
  // Reset interface specs
  form.Interface = '';
  form.Interface1 = '';
  form.Interface2 = '';
  form.Interface3 = '';
  form.Interface4 = '';
  form.Interface5 = '';
  // Reset antenna
  form.antena = '';
  // Reset control unit
  form.cu = '';
  form.cu1 = '';
  form.cu2 = '';
  form.cu3 = '';
  form.cu4 = '';
  // Reset additional interface
  form.aditionalinterface1 = '';
  form.aditionalinterface2 = '';
  form.aditionalinterface3 = '';
  form.aditionalinterface4 = '';
  // Reset network specs
  form.macaddress = '';
  form.routingtable = '';
  // Reset environmental specs
  form.dustproofwaterproof = '';
  form.noise = '';
  form.mtbf = '';
  // Reset temperature & humidity
  form.operatingtemperature = '';
  form.storagetemperature = '';
  form.operatinghumidity = '';
  // Reset power specs
  form.power1 = '';
  form.power2 = '';
  form.power3 = '';
  form.powercomsumptions = '';
  // Reset physical specs
  form.dimensions = '';
  form.stock = 0;
  form.cu5 = '';
  form.aditionalinterface5 = '';
  form.power4 = '';
  form.power5 = '';
  form.power_consumption_with_poe = '';
  form.power_consumption_excluding_poe = '';
  form.poe_budget = '';
  for (let i = 1; i <= 20; i++) form[`spec${i}`] = '';
  for (let i = 1; i <= 20; i++) form[`fitur${i}`] = '';
}

async function saveProduct() {
  saving.value = true;
  try {
    // Filter out empty category pairs and prepare payload
    const validCategories = form.categories.filter(c => c.category_id);
    const payload = { ...form, categories: validCategories };
    
    if (isEditing.value) {
      await api.put(`/public-products/${form.id}`, payload);
      alert(uiText("Produk berhasil diperbarui"));
    } else {
      await api.post('/public-products', payload);
      alert(uiText("Produk berhasil dibuat"));
    }
    closeForm();
    fetchProducts(products.value.current_page);
    fetchCategories();
    fetchBrands();
  } catch (error) {
    console.error('Error saving product:', error);
    alert(error.response?.data?.message || uiText("Gagal menyimpan produk"));
  } finally {
    saving.value = false;
  }
}

async function toggleActive(product) {
  try {
    await api.post(`/public-products/${product.id}/toggle-active`);
    product.is_active = !product.is_active;
  } catch (error) {
    console.error('Error toggling status:', error);
    alert(uiText("Gagal memperbarui status produk"));
  }
}

async function deleteProduct(product) {
  if (!confirm(uiText('ui.confirmDeleteNamed', { p0: product.title }))) return;

  try {
    await api.delete(`/public-products/${product.id}`);
    alert(uiText("Produk berhasil dihapus"));
    fetchProducts(products.value.current_page);
  } catch (error) {
    console.error('Error deleting product:', error);
    alert(uiText("Gagal menghapus produk"));
  }
}

// Excel Export/Import Functions
const fileInput = ref(null);

function exportAll() {
  window.location.href = '/api/public-products/export/all';
}

function exportTemplate() {
  window.location.href = '/api/public-products/export/template';
}

function triggerImport() {
  fileInput.value.click();
}

async function handleFileImport(event) {
  const file = event.target.files[0];
  if (!file) return;

  const formData = new FormData();
  formData.append('file', file);

  try {
    const response = await api.post('/public-products/import', formData, {
      headers: {
        'Content-Type': 'multipart/form-data'
      }
    });

    const result = response.data;
    let message = uiText('ui.importSummary', { p0: result.imported, p1: result.updated });
    
    if (result.errors && result.errors.length > 0) {
      message += `\n\nKesalahan (${result.errors.length}):`;
      result.errors.slice(0, 5).forEach((err, idx) => {
        message += `\n${idx + 1}. ${err.row}: ${err.error}`;
      });
      if (result.errors.length > 5) {
        message += `\n... and ${result.errors.length - 5} more errors`;
      }
    }

    alert(message);
    fetchProducts(products.value.current_page);
    fetchCategories();
    fetchBrands();
  } catch (error) {
    console.error('Error importing products:', error);
    alert(error.response?.data?.message || uiText("Gagal mengimpor produk"));
  } finally {
    // Reset file input
    event.target.value = '';
  }
}
</script>

<style scoped>
.public-products-page {
  padding: 4px;
  min-width: 0;
  max-width: 100%;
}

.page-header {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 16px;
}

.page-header h1 {
  margin: 0;
  font-size: 24px;
}

.header-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
}

.filters-section {
  display: flex;
  gap: 10px;
  margin-bottom: 20px;
  flex-wrap: wrap;
}

.search-input,
.filter-select {
  padding: 8px 12px;
  border: 1px solid #ddd;
  border-radius: 4px;
  font-size: 14px;
}

.search-input {
  flex: 1;
  min-width: 200px;
}

.filter-select {
  min-width: 150px;
}

.table-container {
  --actions-width: 144px;
  --id-width: 64px;
  isolation: isolate;
  overflow: auto;
  max-width: 100%;
  max-height: 70vh;
  background: var(--card);
  border: 1px solid var(--border);
  border-radius: var(--radius-xl);
  box-shadow: var(--shadow-card);
  -webkit-overflow-scrolling: touch;
}

.table-container:focus-visible {
  outline: 2px solid var(--primary);
  outline-offset: 2px;
}

.products-table {
  width: max-content;
  min-width: 100%;
  border-collapse: separate;
  border-spacing: 0;
  color: var(--card-foreground);
}

.products-table th,
.products-table td {
  box-sizing: border-box;
  min-width: 112px;
  padding: 12px 16px;
  text-align: left;
  vertical-align: middle;
  border-bottom: 1px solid var(--border);
  white-space: nowrap;
  font-size: 13px;
}

.products-table th {
  position: sticky;
  top: 0;
  z-index: 3;
  background: var(--muted);
  font-weight: 600;
  color: var(--muted-foreground);
}

.products-table tbody tr {
  background: var(--card);
}

.products-table tbody tr:hover {
  background: var(--muted);
}

.products-table tbody tr:last-child td {
  border-bottom: 0;
}

.sticky-col {
  position: sticky;
  background: inherit;
  z-index: 2;
}

thead .sticky-col {
  background: var(--muted);
  z-index: 4;
}

.products-table .first-col {
  left: 0;
  width: var(--actions-width);
  min-width: var(--actions-width);
  max-width: var(--actions-width);
}

.products-table .second-col {
  left: var(--actions-width);
  width: var(--id-width);
  min-width: var(--id-width);
  max-width: var(--id-width);
  box-shadow: inset -1px 0 var(--border);
  font-variant-numeric: tabular-nums;
}

.products-table :is(th, td):nth-child(4) {
  min-width: 80px;
}

.products-table :is(th, td):nth-child(6) {
  min-width: 160px;
}

.cell-truncate {
  min-width: 220px;
  max-width: 220px;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.stock-badge {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 2.2rem;
  padding: 2px 8px;
  font-size: 11px;
  font-weight: 700;
  border-radius: 9999px;
  background: #e0f2fe;
  color: #0369a1;
}

.product-image {
  width: 48px;
  height: 48px;
  object-fit: cover;
  border-radius: 4px;
}

.no-image {
  width: 48px;
  height: 48px;
  background: var(--muted);
  border-radius: var(--radius-md);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 11px;
  color: var(--muted-foreground);
}

.product-title {
  font-weight: 600;
}

.product-subtitle {
  font-size: 12px;
  color: #666;
}

.status-badge {
  padding: 4px 8px;
  border-radius: 4px;
  font-size: 12px;
  font-weight: 500;
}

.status-badge.active {
  background: #d4edda;
  color: #155724;
}

.status-badge.inactive {
  background: #f8d7da;
  color: #721c24;
}

.actions {
  display: inline-flex;
  align-items: center;
  gap: 4px;
}

.btn-icon {
  background: none;
  border: none;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  width: 32px;
  height: 32px;
  padding: 0;
  border-radius: var(--radius-md);
  color: var(--muted-foreground);
  transition: color 0.2s;
}

.btn-icon:hover {
  color: var(--primary);
  background: var(--accent);
}

.btn-icon:focus-visible {
  outline: 2px solid var(--primary);
  outline-offset: 2px;
}

.btn-icon.btn-danger:hover {
  color: #dc3545;
}

.pagination {
  display: flex;
  justify-content: center;
  align-items: center;
  gap: 10px;
  margin-top: 20px;
}

.page-info {
  padding: 0 10px;
}

.btn {
  padding: 8px 16px;
  border: 1px solid #ddd;
  background: white;
  border-radius: 4px;
  cursor: pointer;
  transition: all 0.2s;
}

.btn:hover:not(:disabled) {
  background: #f5f5f5;
}

.btn:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.btn-primary {
  background: #007bff;
  color: white;
  border-color: #007bff;
}

.btn-primary:hover:not(:disabled) {
  background: #0056b3;
  border-color: #0056b3;
}

.btn-secondary {
  background: #6c757d;
  color: white;
  border-color: #6c757d;
}

.btn-secondary:hover:not(:disabled) {
  background: #5a6268;
  border-color: #545b62;
}

.modal {
  position: fixed;
  top: 0;
  left: 0;
  right: 0;
  bottom: 0;
  background: rgba(0, 0, 0, 0.5);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 1000;
}

.modal-content {
  background: white;
  border-radius: 8px;
  width: 90%;
  max-width: 900px;
  max-height: 90vh;
  overflow-y: auto;
}

.modal-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 20px;
  border-bottom: 1px solid #eee;
}

.modal-header h2 {
  margin: 0;
}

.btn-close {
  background: none;
  border: none;
  font-size: 24px;
  cursor: pointer;
  color: #666;
}

.modal-body {
  padding: 20px;
}

.form-grid {
  display: grid;
  grid-template-columns: 1fr;
  gap: 15px;
}

@media (min-width: 640px) {
  .form-grid {
    grid-template-columns: repeat(2, 1fr);
  }
}

.form-group {
  display: flex;
  flex-direction: column;
  min-width: 0;
}

.form-group label {
  margin-bottom: 5px;
  font-weight: 500;
  font-size: 14px;
}

.form-input {
  padding: 8px 12px;
  border: 1px solid #ddd;
  border-radius: 4px;
  font-size: 14px;
  width: 100%;
  min-width: 0;
}

.form-input:focus {
  outline: none;
  border-color: #007bff;
}

@media (min-width: 640px) {
  .col-span-2 {
    grid-column: span 2;
  }
}

.form-section {
  margin-top: 20px;
  padding-top: 20px;
  border-top: 1px solid #eee;
}

.form-section h3 {
  margin: 0 0 15px 0;
  font-size: 16px;
}

.form-actions {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
  margin-top: 20px;
  padding-top: 20px;
  border-top: 1px solid #eee;
}

.text-center {
  text-align: center;
  padding: 20px;
}

/* Category display styles */
.category-tags {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}

.category-tag {
  display: inline-flex;
  align-items: center;
  padding: 2px 8px;
  font-size: 11px;
  border-radius: 12px;
  background: #e0e7ff;
  color: #4338ca;
}

.category-tag.legacy {
  background: #f3f4f6;
  color: #374151;
}

.category-tag .sub-category {
  color: #6366f1;
  margin-left: 2px;
}

.no-category {
  color: #9ca3af;
}

/* Category pair form styles */
.section-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 15px;
}

.section-header h3 {
  margin: 0;
}

.btn-sm {
  padding: 4px 12px;
  font-size: 12px;
}

.no-categories {
  color: #6b7280;
  font-size: 14px;
  padding: 12px;
  background: #f9fafb;
  border-radius: 6px;
  text-align: center;
}

.category-pairs {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.category-pair-row {
  display: flex;
  gap: 12px;
  align-items: flex-end;
  padding: 12px;
  background: #f9fafb;
  border-radius: 6px;
  border: 1px solid #e5e7eb;
}

.category-pair-row .form-group {
  flex: 1;
  margin-bottom: 0;
}

.category-pair-row .btn-icon {
  margin-bottom: 4px;
}
</style>
