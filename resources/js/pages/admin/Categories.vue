<template>
  <div class="space-y-4 min-w-0">
    <!-- Top Header & Summary -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
      <div>
        <h2 class="text-2xl font-bold tracking-tight text-slate-900">{{ $t('pageTitles.Categories') }}</h2>
        <div class="mt-1 flex flex-wrap items-center gap-2 text-xs text-slate-500">
          <span class="inline-flex items-center gap-1 rounded-full bg-indigo-50 px-2.5 py-0.5 font-medium text-indigo-700 ring-1 ring-inset ring-indigo-600/15">
            {{ categories.length }} {{ $t('pageTitles.Categories') }}
          </span>
          <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 font-medium text-emerald-700 ring-1 ring-inset ring-emerald-600/15">
            {{ totalSubcategories }} {{ $t('ui.subcategories') }}
          </span>
          <span class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2.5 py-0.5 font-medium text-slate-700">
            {{ totalLinkedProducts }} {{ $t('ui.products') }}
          </span>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <div class="relative flex-1 sm:w-64">
          <svg class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35m1.85-5.15a7 7 0 11-14 0 7 7 0 0114 0z" />
          </svg>
          <input
            v-model="searchQuery"
            type="search"
            :placeholder="$t('categoriesPage.searchPlaceholder')"
            class="w-full rounded-xl border border-slate-200 bg-white pl-9 pr-3 py-2 text-sm text-slate-800 placeholder:text-slate-400 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
          />
        </div>

        <button
          v-if="categories.length"
          type="button"
          @click="toggleExpandAll"
          class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 transition"
        >
          {{ allExpanded ? $t('categoriesPage.collapseAll') : $t('categoriesPage.expandAll') }}
        </button>

        <button
          v-if="canManage"
          type="button"
          @click="toggleCreateCategory"
          :class="[
            'inline-flex items-center gap-1.5 rounded-xl px-4 py-2 text-sm font-semibold shadow-xs transition',
            creatingCategory
              ? 'bg-slate-200 text-slate-800 hover:bg-slate-300'
              : 'bg-indigo-600 text-white hover:bg-indigo-700',
          ]"
        >
          <span>{{ creatingCategory ? '×' : '+' }}</span>
          <span>{{ creatingCategory ? $t('common.cancel') : $t('categoriesPage.newCategory') }}</span>
        </button>
      </div>
    </div>

    <!-- Inline Feedback Banner (No Popups) -->
    <div
      v-if="banner.message"
      role="status"
      :class="[
        'flex items-center justify-between gap-3 rounded-xl border px-4 py-2.5 text-sm',
        banner.type === 'error'
          ? 'border-rose-200 bg-rose-50 text-rose-800'
          : 'border-emerald-200 bg-emerald-50 text-emerald-800',
      ]"
    >
      <span>{{ banner.message }}</span>
      <button type="button" @click="banner.message = ''" class="text-xs font-semibold opacity-70 hover:opacity-100">✕</button>
    </div>

    <!-- Inline Create Category Panel -->
    <form
      v-if="creatingCategory && canManage"
      @submit.prevent="submitCreateCategory"
      class="rounded-2xl border border-indigo-200 bg-linear-to-br from-indigo-50/70 to-white p-4 shadow-xs space-y-3"
    >
      <div class="flex items-center justify-between">
        <h3 class="text-sm font-semibold text-indigo-950">{{ $t('ui.addNewCategory') }}</h3>
        <span class="text-xs text-slate-500">{{ $t('categoriesPage.inlineHint') }}</span>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-start">
        <div class="sm:col-span-4">
          <label class="block text-xs font-medium text-slate-700 mb-1">{{ $t('ui.categoryName') }}</label>
          <input
            v-model="newCategoryForm.name"
            required
            maxlength="100"
            :placeholder="$t('ui.eGXgsponSwitchWireless')"
            class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
          />
        </div>
        <div class="sm:col-span-6">
          <label class="block text-xs font-medium text-slate-700 mb-1">{{ $t('projectInvestment.description') }}</label>
          <input
            v-model="newCategoryForm.description"
            maxlength="1000"
            :placeholder="$t('ui.optionalDescription')"
            class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
          />
        </div>
        <div class="sm:col-span-2 flex sm:justify-end gap-2 sm:pt-5">
          <button
            type="submit"
            :disabled="saving || !newCategoryForm.name.trim()"
            class="flex-1 sm:flex-initial rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-50 transition"
          >
            {{ saving ? $t('sales.saving') : $t('common.save') }}
          </button>
        </div>
      </div>
    </form>

    <!-- Loading Skeleton -->
    <div v-if="loading" class="space-y-3">
      <div v-for="n in 3" :key="n" class="h-20 rounded-2xl border border-slate-200 bg-white p-4 animate-pulse flex items-center justify-between">
        <div class="space-y-2">
          <div class="h-4 w-40 rounded bg-slate-200"></div>
          <div class="h-3 w-64 rounded bg-slate-100"></div>
        </div>
        <div class="h-7 w-28 rounded-lg bg-slate-100"></div>
      </div>
    </div>

    <!-- Empty State -->
    <div
      v-else-if="!filteredCategories.length"
      class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center"
    >
      <p class="text-sm font-medium text-slate-700">
        {{ searchQuery.trim() ? $t('categoriesPage.noSearchMatch') : $t('ui.noCategoriesFoundClickAddCategoryToCreateOne') }}
      </p>
      <button
        v-if="searchQuery.trim()"
        type="button"
        @click="searchQuery = ''"
        class="mt-3 text-xs font-semibold text-indigo-600 hover:underline"
      >
        {{ $t('ui.resetFilter') }}
      </button>
    </div>

    <!-- Category Cards List -->
    <div v-else class="space-y-3">
      <div
        v-for="category in filteredCategories"
        :key="category.id"
        class="rounded-2xl border border-slate-200 bg-white shadow-xs transition hover:border-slate-300 overflow-hidden"
      >
        <!-- Category Header / Inline Edit Mode -->
        <div class="p-4">
          <form
            v-if="editingCategoryId === category.id"
            @submit.prevent="submitEditCategory(category)"
            class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-center"
          >
            <div class="sm:col-span-4">
              <label class="block text-[11px] font-semibold uppercase tracking-wide text-slate-500 mb-1">{{ $t('ui.categoryName') }}</label>
              <input
                v-model="editCategoryForm.name"
                required
                maxlength="100"
                class="w-full rounded-xl border border-indigo-300 bg-white px-3 py-1.5 text-sm font-medium focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
              />
            </div>
            <div class="sm:col-span-5">
              <label class="block text-[11px] font-semibold uppercase tracking-wide text-slate-500 mb-1">{{ $t('projectInvestment.description') }}</label>
              <input
                v-model="editCategoryForm.description"
                maxlength="1000"
                :placeholder="$t('ui.optionalDescription')"
                class="w-full rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
              />
            </div>
            <div class="sm:col-span-3 flex justify-end gap-2 sm:pt-4">
              <button
                type="button"
                @click="editingCategoryId = null"
                :disabled="saving"
                class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-50"
              >
                {{ $t('common.cancel') }}
              </button>
              <button
                type="submit"
                :disabled="saving || !editCategoryForm.name.trim()"
                class="rounded-xl bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-indigo-700 disabled:opacity-50"
              >
                {{ saving ? $t('sales.saving') : $t('common.save') }}
              </button>
            </div>
          </form>

          <!-- Normal Category Header -->
          <div v-else class="flex flex-wrap items-center justify-between gap-3">
            <div
              class="flex items-center gap-3 min-w-0 flex-1 cursor-pointer select-none"
              @click="toggleCategory(category.id)"
            >
              <button
                type="button"
                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-600 hover:bg-indigo-50 hover:text-indigo-600 transition"
                :aria-expanded="isCategoryExpanded(category.id)"
              >
                <svg
                  :class="['h-4 w-4 transition-transform duration-200', isCategoryExpanded(category.id) ? 'rotate-90 text-indigo-600' : '']"
                  fill="none"
                  stroke="currentColor"
                  viewBox="0 0 24 24"
                >
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                </svg>
              </button>

              <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                  <h3 class="text-base font-bold text-slate-900 truncate">{{ category.name }}</h3>
                  <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600">
                    {{ category.sub_categories?.length || 0 }} {{ $t('ui.subcategories') }}
                  </span>
                  <span
                    v-if="Number(category.products_count) > 0"
                    class="rounded-full bg-indigo-50 px-2 py-0.5 text-[11px] font-medium text-indigo-700"
                  >
                    {{ category.products_count }} {{ $t('ui.products') }}
                  </span>
                </div>
                <p v-if="category.description" class="mt-0.5 text-xs text-slate-500 truncate">
                  {{ category.description }}
                </p>
              </div>
            </div>

            <!-- Category Inline Actions / Inline Delete Confirmation -->
            <div v-if="canManage" class="flex flex-wrap items-center gap-1.5">
              <template v-if="deletingKey === `cat-${category.id}`">
                <div class="flex flex-wrap items-center gap-2 rounded-xl border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs">
                  <span class="font-medium text-rose-900">
                    {{ $t('categoriesPage.confirmDeleteCategory', { name: category.name }) }}
                    <span v-if="Number(category.products_count) > 0" class="text-rose-700 font-normal">
                      ({{ $t('categoriesPage.productsSafeHint', { count: category.products_count }) }})
                    </span>
                  </span>
                  <button
                    type="button"
                    @click="executeDeleteCategory(category)"
                    :disabled="saving"
                    class="rounded-lg bg-rose-600 px-2.5 py-1 font-semibold text-white hover:bg-rose-700 disabled:opacity-50"
                  >
                    {{ saving ? $t('ui.deleting') : $t('ui.yesDelete') }}
                  </button>
                  <button
                    type="button"
                    @click="deletingKey = ''"
                    :disabled="saving"
                    class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 font-medium text-slate-700 hover:bg-slate-50"
                  >
                    {{ $t('common.cancel') }}
                  </button>
                </div>
              </template>

              <template v-else>
                <button
                  type="button"
                  @click="startAddSubcategory(category)"
                  class="inline-flex items-center gap-1 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-700 hover:bg-emerald-100 transition"
                >
                  <span>+</span>
                  <span>{{ $t('categoriesPage.addSub') }}</span>
                </button>
                <button
                  type="button"
                  @click="startEditCategory(category)"
                  class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:border-indigo-200 hover:bg-indigo-50 hover:text-indigo-700 transition"
                >
                  {{ $t('categoriesPage.editBtn') }}
                </button>
                <button
                  type="button"
                  @click="deletingKey = `cat-${category.id}`"
                  class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-rose-600 hover:border-rose-200 hover:bg-rose-50 transition"
                >
                  {{ $t('common.delete') }}
                </button>
              </template>
            </div>
          </div>
        </div>

        <!-- Expanded Subcategories Section -->
        <div
          v-if="isCategoryExpanded(category.id)"
          class="border-t border-slate-100 bg-slate-50/60 px-4 py-3 space-y-2.5"
        >
          <!-- Inline Add Subcategory Form -->
          <form
            v-if="addingSubForCategoryId === category.id && canManage"
            @submit.prevent="submitCreateSubcategory(category)"
            class="rounded-xl border border-emerald-200 bg-white p-3 shadow-2xs grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-center"
          >
            <div class="sm:col-span-4">
              <input
                v-model="newSubcategoryForm.name"
                required
                maxlength="100"
                :placeholder="$t('ui.eGOnuOltL2Switch')"
                :aria-label="$t('ui.subcategoryName')"
                class="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20"
              />
            </div>
            <div class="sm:col-span-5">
              <input
                v-model="newSubcategoryForm.description"
                maxlength="1000"
                :placeholder="$t('ui.optionalDescription')"
                :aria-label="$t('projectInvestment.description')"
                class="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20"
              />
            </div>
            <div class="sm:col-span-3 flex justify-end gap-2">
              <button
                type="button"
                @click="addingSubForCategoryId = null"
                :disabled="saving"
                class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-600 hover:bg-slate-50"
              >
                {{ $t('common.cancel') }}
              </button>
              <button
                type="submit"
                :disabled="saving || !newSubcategoryForm.name.trim()"
                class="rounded-lg bg-emerald-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700 disabled:opacity-50"
              >
                {{ saving ? $t('sales.saving') : $t('common.save') }}
              </button>
            </div>
          </form>

          <!-- Empty Subcategory Message -->
          <div
            v-if="!(category.filteredSubCategories || category.sub_categories || []).length && addingSubForCategoryId !== category.id"
            class="flex items-center justify-between rounded-xl border border-dashed border-slate-200 bg-white/70 px-4 py-3 text-xs text-slate-500"
          >
            <span>{{ $t('ui.noSubcategoriesYet') }}</span>
            <button
              v-if="canManage"
              type="button"
              @click="startAddSubcategory(category)"
              class="font-semibold text-emerald-700 hover:underline"
            >
              + {{ $t('categoriesPage.addFirstSub') }}
            </button>
          </div>

          <!-- Subcategories List -->
          <div v-else class="space-y-2">
            <div
              v-for="sub in (category.filteredSubCategories || category.sub_categories || [])"
              :key="sub.id"
              class="rounded-xl border border-slate-200/80 bg-white px-3.5 py-2.5 transition hover:border-slate-300"
            >
              <!-- Inline Edit Subcategory Form -->
              <form
                v-if="editingSubcategoryId === sub.id"
                @submit.prevent="submitEditSubcategory(sub)"
                class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-center"
              >
                <div class="sm:col-span-3">
                  <label class="block text-[10px] font-semibold uppercase text-slate-400 mb-0.5">{{ $t('ui.subcategoryName') }}</label>
                  <input
                    v-model="editSubcategoryForm.name"
                    required
                    maxlength="100"
                    class="w-full rounded-lg border border-indigo-300 px-2.5 py-1.5 text-sm font-medium focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
                  />
                </div>
                <div class="sm:col-span-4">
                  <label class="block text-[10px] font-semibold uppercase text-slate-400 mb-0.5">{{ $t('projectInvestment.description') }}</label>
                  <input
                    v-model="editSubcategoryForm.description"
                    maxlength="1000"
                    :placeholder="$t('ui.optionalDescription')"
                    class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
                  />
                </div>
                <div class="sm:col-span-2">
                  <label class="block text-[10px] font-semibold uppercase text-slate-400 mb-0.5">{{ $t('pageTitles.Categories') }}</label>
                  <select
                    v-model="editSubcategoryForm.category_id"
                    class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-xs bg-white focus:border-indigo-500 focus:outline-none"
                  >
                    <option v-for="cat in categories" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
                  </select>
                </div>
                <div class="sm:col-span-3 flex justify-end gap-1.5 sm:pt-3.5">
                  <button
                    type="button"
                    @click="editingSubcategoryId = null"
                    :disabled="saving"
                    class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-600 hover:bg-slate-50"
                  >
                    {{ $t('common.cancel') }}
                  </button>
                  <button
                    type="submit"
                    :disabled="saving || !editSubcategoryForm.name.trim()"
                    class="rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-700 disabled:opacity-50"
                  >
                    {{ saving ? $t('sales.saving') : $t('common.save') }}
                  </button>
                </div>
              </form>

              <!-- Normal Subcategory Row -->
              <div v-else class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2.5 min-w-0 flex-1">
                  <span class="h-2 w-2 shrink-0 rounded-full bg-indigo-400"></span>
                  <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                      <span class="text-sm font-semibold text-slate-800">{{ sub.name }}</span>
                      <button
                        v-if="(sub.products?.length || sub.products_count || 0) > 0"
                        type="button"
                        @click="toggleSubProducts(sub.id)"
                        class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-700 hover:bg-indigo-50 hover:text-indigo-700 transition"
                      >
                        <span>{{ sub.products_count || sub.products?.length || 0 }} {{ $t('ui.products') }}</span>
                        <svg :class="['h-3 w-3 transition-transform', expandedSubProducts.has(sub.id) ? 'rotate-180' : '']" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                        </svg>
                      </button>
                      <span v-else class="text-[11px] text-slate-400">0 {{ $t('ui.products') }}</span>
                    </div>
                    <p v-if="sub.description" class="text-xs text-slate-500 truncate">{{ sub.description }}</p>
                  </div>
                </div>

                <!-- Subcategory Inline Actions / Inline Delete Confirmation -->
                <div v-if="canManage" class="flex flex-wrap items-center gap-1.5">
                  <template v-if="deletingKey === `sub-${sub.id}`">
                    <div class="flex flex-wrap items-center gap-2 rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-1 text-xs">
                      <span class="font-medium text-rose-900">
                        {{ $t('categoriesPage.confirmDeleteSub', { name: sub.name }) }}
                        <span v-if="Number(sub.products_count) > 0" class="text-rose-700 font-normal">
                          ({{ $t('categoriesPage.productsSafeHint', { count: sub.products_count }) }})
                        </span>
                      </span>
                      <button
                        type="button"
                        @click="executeDeleteSubcategory(sub)"
                        :disabled="saving"
                        class="rounded-md bg-rose-600 px-2 py-0.5 font-semibold text-white hover:bg-rose-700 disabled:opacity-50"
                      >
                        {{ saving ? $t('ui.deleting') : $t('ui.yesDelete') }}
                      </button>
                      <button
                        type="button"
                        @click="deletingKey = ''"
                        :disabled="saving"
                        class="rounded-md border border-slate-200 bg-white px-2 py-0.5 font-medium text-slate-700 hover:bg-slate-50"
                      >
                        {{ $t('common.cancel') }}
                      </button>
                    </div>
                  </template>

                  <template v-else>
                    <button
                      type="button"
                      @click="startEditSubcategory(category, sub)"
                      class="rounded-lg px-2.5 py-1 text-xs font-medium text-slate-600 hover:bg-indigo-50 hover:text-indigo-700 transition"
                    >
                      {{ $t('categoriesPage.editBtn') }}
                    </button>
                    <button
                      type="button"
                      @click="deletingKey = `sub-${sub.id}`"
                      class="rounded-lg px-2.5 py-1 text-xs font-medium text-rose-600 hover:bg-rose-50 transition"
                    >
                      {{ $t('common.delete') }}
                    </button>
                  </template>
                </div>
              </div>

              <!-- Collapsible Linked Products Chips/List -->
              <div
                v-if="expandedSubProducts.has(sub.id) && sub.products?.length"
                class="mt-2.5 border-t border-slate-100 pt-2.5"
              >
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-1.5 max-h-44 overflow-y-auto pr-1">
                  <div
                    v-for="product in sub.products"
                    :key="product.id"
                    class="flex items-center justify-between gap-2 rounded-lg bg-slate-50 px-2.5 py-1.5 text-xs border border-slate-100"
                  >
                    <span class="font-medium text-slate-700 truncate">{{ product.title }}</span>
                    <span v-if="product.brand || product.sku" class="shrink-0 text-[11px] text-slate-400 font-mono">
                      {{ product.brand || product.sku }}
                    </span>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import api from '../../services/api';
import { useAuthStore } from '../../stores/auth';

const { t } = useI18n();
const auth = useAuthStore();
const canManage = computed(() => ['superadmin', 'admin', 'sales', 'staff'].includes(auth.user?.role));

const categories = ref([]);
const loading = ref(true);
const saving = ref(false);
const searchQuery = ref('');
const banner = ref({ message: '', type: 'success' });

const expandedCategoryIds = ref(new Set());
const expandedSubProducts = ref(new Set());

// Inline Create / Edit / Delete States (Zero Popups)
const creatingCategory = ref(false);
const newCategoryForm = ref({ name: '', description: '' });

const editingCategoryId = ref(null);
const editCategoryForm = ref({ name: '', description: '' });

const addingSubForCategoryId = ref(null);
const newSubcategoryForm = ref({ name: '', description: '' });

const editingSubcategoryId = ref(null);
const editSubcategoryForm = ref({ category_id: '', name: '', description: '' });

const deletingKey = ref('');

let bannerTimer = null;
const notify = (message, type = 'success') => {
  banner.value = { message, type };
  clearTimeout(bannerTimer);
  if (type === 'success') {
    bannerTimer = setTimeout(() => {
      banner.value.message = '';
    }, 3500);
  }
};

const extractError = (err, fallbackKey) =>
  Object.values(err.response?.data?.errors || {}).flat()[0] ||
  err.response?.data?.message ||
  t(fallbackKey);

const loadCategories = async (preserveExpansion = false) => {
  if (!preserveExpansion) loading.value = true;
  try {
    const response = await api.get('/categories');
    categories.value = response.data || [];
    if (!preserveExpansion) {
      expandedCategoryIds.value = new Set(categories.value.map(c => c.id));
    }
  } catch (err) {
    notify(extractError(err, 'ui.failedToLoadCategories'), 'error');
  } finally {
    loading.value = false;
  }
};

const totalSubcategories = computed(() =>
  categories.value.reduce((sum, cat) => sum + (cat.sub_categories?.length || 0), 0)
);
const totalLinkedProducts = computed(() =>
  categories.value.reduce((sum, cat) => sum + (Number(cat.products_count) || 0), 0)
);

const filteredCategories = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return categories.value;
  return categories.value
    .map(cat => {
      const catMatch =
        String(cat.name || '').toLowerCase().includes(q) ||
        String(cat.description || '').toLowerCase().includes(q);
      const matchingSubs = (cat.sub_categories || []).filter(sub =>
        String(sub.name || '').toLowerCase().includes(q) ||
        String(sub.description || '').toLowerCase().includes(q) ||
        (sub.products || []).some(p =>
          String(p.title || '').toLowerCase().includes(q) ||
          String(p.brand || '').toLowerCase().includes(q) ||
          String(p.sku || '').toLowerCase().includes(q)
        )
      );
      if (catMatch) return { ...cat, filteredSubCategories: cat.sub_categories || [] };
      if (matchingSubs.length) return { ...cat, filteredSubCategories: matchingSubs };
      return null;
    })
    .filter(Boolean);
});

const isCategoryExpanded = id =>
  Boolean(searchQuery.value.trim()) || expandedCategoryIds.value.has(id);

const allExpanded = computed(() =>
  categories.value.length > 0 && categories.value.every(c => expandedCategoryIds.value.has(c.id))
);

const toggleExpandAll = () => {
  if (allExpanded.value) {
    expandedCategoryIds.value = new Set();
  } else {
    expandedCategoryIds.value = new Set(categories.value.map(c => c.id));
  }
};

const toggleCategory = id => {
  const next = new Set(expandedCategoryIds.value);
  if (next.has(id)) next.delete(id);
  else next.add(id);
  expandedCategoryIds.value = next;
};

const toggleSubProducts = subId => {
  const next = new Set(expandedSubProducts.value);
  if (next.has(subId)) next.delete(subId);
  else next.add(subId);
  expandedSubProducts.value = next;
};

// Category CRUD
const toggleCreateCategory = () => {
  creatingCategory.value = !creatingCategory.value;
  if (creatingCategory.value) {
    newCategoryForm.value = { name: '', description: '' };
    editingCategoryId.value = null;
    deletingKey.value = '';
  }
};

const submitCreateCategory = async () => {
  if (saving.value || !newCategoryForm.value.name.trim()) return;
  saving.value = true;
  try {
    const res = await api.post('/categories', {
      name: newCategoryForm.value.name.trim(),
      description: newCategoryForm.value.description.trim() || null,
    });
    creatingCategory.value = false;
    newCategoryForm.value = { name: '', description: '' };
    await loadCategories(true);
    if (res.data?.id) {
      const next = new Set(expandedCategoryIds.value);
      next.add(res.data.id);
      expandedCategoryIds.value = next;
    }
    notify(t('categoriesPage.categorySaved'));
  } catch (err) {
    notify(extractError(err, 'ui.failedToSaveCategory'), 'error');
  } finally {
    saving.value = false;
  }
};

const startEditCategory = category => {
  creatingCategory.value = false;
  deletingKey.value = '';
  editingSubcategoryId.value = null;
  editingCategoryId.value = category.id;
  editCategoryForm.value = {
    name: category.name || '',
    description: category.description || '',
  };
};

const submitEditCategory = async category => {
  if (saving.value || !editCategoryForm.value.name.trim()) return;
  saving.value = true;
  try {
    await api.put(`/categories/${category.id}`, {
      name: editCategoryForm.value.name.trim(),
      description: editCategoryForm.value.description.trim() || null,
    });
    editingCategoryId.value = null;
    await loadCategories(true);
    notify(t('categoriesPage.categoryUpdated'));
  } catch (err) {
    notify(extractError(err, 'ui.failedToSaveCategory'), 'error');
  } finally {
    saving.value = false;
  }
};

const executeDeleteCategory = async category => {
  if (saving.value) return;
  saving.value = true;
  try {
    await api.delete(`/categories/${category.id}`);
    deletingKey.value = '';
    const next = new Set(expandedCategoryIds.value);
    next.delete(category.id);
    expandedCategoryIds.value = next;
    await loadCategories(true);
    notify(t('categoriesPage.categoryDeleted'));
  } catch (err) {
    notify(extractError(err, 'ui.failedToDeleteItem'), 'error');
  } finally {
    saving.value = false;
  }
};

// Subcategory CRUD
const startAddSubcategory = category => {
  deletingKey.value = '';
  editingCategoryId.value = null;
  editingSubcategoryId.value = null;
  const next = new Set(expandedCategoryIds.value);
  next.add(category.id);
  expandedCategoryIds.value = next;
  addingSubForCategoryId.value = category.id;
  newSubcategoryForm.value = { name: '', description: '' };
};

const submitCreateSubcategory = async category => {
  if (saving.value || !newSubcategoryForm.value.name.trim()) return;
  saving.value = true;
  try {
    await api.post('/subcategories', {
      category_id: category.id,
      name: newSubcategoryForm.value.name.trim(),
      description: newSubcategoryForm.value.description.trim() || null,
    });
    addingSubForCategoryId.value = null;
    newSubcategoryForm.value = { name: '', description: '' };
    await loadCategories(true);
    notify(t('categoriesPage.subcategorySaved'));
  } catch (err) {
    notify(extractError(err, 'ui.failedToSaveSubcategory'), 'error');
  } finally {
    saving.value = false;
  }
};

const startEditSubcategory = (category, sub) => {
  deletingKey.value = '';
  addingSubForCategoryId.value = null;
  editingCategoryId.value = null;
  editingSubcategoryId.value = sub.id;
  editSubcategoryForm.value = {
    category_id: sub.category_id || category.id,
    name: sub.name || '',
    description: sub.description || '',
  };
};

const submitEditSubcategory = async sub => {
  if (saving.value || !editSubcategoryForm.value.name.trim()) return;
  saving.value = true;
  try {
    await api.put(`/subcategories/${sub.id}`, {
      category_id: editSubcategoryForm.value.category_id,
      name: editSubcategoryForm.value.name.trim(),
      description: editSubcategoryForm.value.description.trim() || null,
    });
    editingSubcategoryId.value = null;
    await loadCategories(true);
    notify(t('categoriesPage.subcategoryUpdated'));
  } catch (err) {
    notify(extractError(err, 'ui.failedToSaveSubcategory'), 'error');
  } finally {
    saving.value = false;
  }
};

const executeDeleteSubcategory = async sub => {
  if (saving.value) return;
  saving.value = true;
  try {
    await api.delete(`/subcategories/${sub.id}`);
    deletingKey.value = '';
    await loadCategories(true);
    notify(t('categoriesPage.subcategoryDeleted'));
  } catch (err) {
    notify(extractError(err, 'ui.failedToDeleteItem'), 'error');
  } finally {
    saving.value = false;
  }
};

onMounted(() => loadCategories(false));
</script>
