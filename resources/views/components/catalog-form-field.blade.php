@props(['field'])

@php
    $key = $field['key'];
    $type = $field['type'] ?? 'text';
    $icon = $field['icon'] ?? 'user';
    $iconTone = $field['iconTone'] ?? 'primary';
    $colSpan = (int) ($field['colSpan'] ?? ($field['wide'] ?? false ? 3 : 1));
    $colClass = match ($colSpan) {
        3 => 'md:col-span-2 lg:col-span-3',
        2 => 'md:col-span-2',
        default => '',
    };
    $checkboxStyle = $field['checkboxStyle'] ?? 'default';
@endphp

<div @class(['space-y-1', $colClass]) x-show="fieldVisible('{{ $key }}')" x-cloak>
    @if ($type === 'evidence')
        @php $collapsible = !empty($field['collapsible']); @endphp
        @if ($collapsible)
            <div class="flex items-center justify-between border-b border-dashed border-gray-300 pb-1">
                <label class="mb-0 flex items-center gap-2 text-sm font-medium text-gray-700">
                    <x-form-field-icon :name="$icon" :tone="$iconTone" />
                    <span x-text="text(@js($field['label']))"></span>
                </label>
                <button type="button"
                    class="text-[10px] font-bold uppercase tracking-wider text-[var(--nttu-primary)] hover:opacity-80"
                    @click="evidencePanelExpanded = !evidencePanelExpanded"
                    x-text="evidencePanelExpanded ? 'Thu gọn' : 'Mở rộng'"></button>
            </div>
            <div x-show="evidencePanelExpanded" x-cloak class="mt-3" :class="isViewMode && 'pointer-events-none opacity-80'">
                <x-evidence-input-panel />
            </div>
        @else
        <label class="flex items-center gap-2 text-sm font-medium text-gray-700">
            <x-form-field-icon :name="$icon" :tone="$iconTone" />
            <span x-text="text(@js($field['label']))"></span>
        </label>
        <div class="rounded-lg border bg-white p-3" :class="isViewMode && 'pointer-events-none opacity-80'">
            <x-evidence-input-panel />
        </div>
        @endif
    @elseif ($type === 'violation_student_id')
        <x-violation-student-id-field :field="$field" />
    @elseif ($type === 'violation_class')
        <x-violation-creatable-select-field :field="$field" list-id="violation-class-options" placeholder="Chọn hoặc nhập lớp..." />
    @elseif ($type === 'violation_department')
        <x-violation-creatable-select-field :field="$field" list-id="violation-department-options" placeholder="Chọn hoặc nhập khoa..." />
    @elseif ($type === 'department_select')
        <x-department-select-field :field="$field" />
    @elseif ($type === 'signature_pad')
        <x-violation-signature-field :field="$field" />
    @elseif ($type === 'violation_verification')
        <x-violation-verification-panel :field="$field" />
    @elseif ($type === 'checkbox' && $checkboxStyle === 'switch')
        @if (!empty($field['alignInput']))
            <label class="pointer-events-none flex items-center gap-2 text-sm text-gray-500 opacity-0" aria-hidden="true">
                <x-form-field-icon :name="$icon" :tone="$iconTone" />
                <span x-text="text(@js($field['label']))"></span>
            </label>
        @endif
        <div @class([
            'flex h-10 items-center justify-between rounded-md border border-gray-200 px-3',
            empty($field['alignInput']) ? 'mt-auto' : null,
        ])>
            <label class="flex items-center gap-2 text-sm font-medium text-gray-700">
                <x-form-field-icon :name="$icon" :tone="$field['iconTone'] ?? ($key === 'is_inactive' ? 'destructive' : 'primary')" />
                <span x-text="text(@js($field['label']))"></span>
            </label>
            <template x-if="fieldReadOnly('{{ $key }}')">
                <span class="text-sm font-bold" x-text="fieldDisplayValue('{{ $key }}')"></span>
            </template>
            <template x-if="!fieldReadOnly('{{ $key }}')">
                <input type="checkbox" class="h-4 w-4 rounded border-gray-300 text-[var(--nttu-primary)]"
                       :checked="!!form['{{ $key }}']"
                       @change="form['{{ $key }}'] = $event.target.checked">
            </template>
        </div>
    @elseif ($type === 'checkbox')
        <label class="flex items-center gap-2 text-sm font-medium text-gray-700">
            <template x-if="!fieldReadOnly('{{ $key }}')">
                <input type="checkbox" class="h-4 w-4 rounded border-gray-300"
                       :checked="!!form['{{ $key }}']"
                       @change="form['{{ $key }}'] = $event.target.checked">
            </template>
            <x-form-field-icon :name="$icon" :tone="$iconTone" />
            <span x-text="text(@js($field['label']))"></span>
            <template x-if="fieldReadOnly('{{ $key }}')">
                <span class="font-bold" x-text="fieldDisplayValue('{{ $key }}')"></span>
            </template>
        </label>
    @elseif ($type === 'avatar')
        <x-avatar-input :field-key="$key" :label="$field['label']" />
    @elseif ($type === 'hidden')
        <input type="hidden" x-model="form['{{ $key }}']">
    @elseif ($type === 'ckeditor')
        <label class="flex items-center gap-2 text-sm text-gray-500">
            <x-form-field-icon :name="$icon" :tone="$iconTone" />
            <span>
                <span x-text="text(@js($field['label']))"></span>@if (!empty($field['required'])) *@endif
            </span>
        </label>
        <div x-show="fieldReadOnly('{{ $key }}')" x-cloak class="prose prose-sm max-w-none text-slate-800" x-html="form['{{ $key }}'] || ''"></div>
        <div x-show="!fieldReadOnly('{{ $key }}') && ckeditorErrors['{{ $key }}']" x-cloak class="space-y-1">
            <p class="text-xs text-amber-600">Trình soạn thảo nâng cao không tải được (<span x-text="ckeditorErrors['{{ $key }}']"></span>). Đang dùng ô nhập văn bản thường.</p>
            <textarea rows="10" class="w-full rounded-md border border-slate-200 p-2 text-sm" x-model="form['{{ $key }}']"></textarea>
        </div>
        <div x-show="!fieldReadOnly('{{ $key }}') && !ckeditorErrors['{{ $key }}']" class="relative">
            <div x-show="ckeditorMounting"
                 x-cloak
                 class="absolute inset-0 z-10 flex min-h-[220px] items-center justify-center rounded-md border border-slate-200 bg-slate-50 text-sm text-slate-500">
                Đang tải trình soạn thảo...
            </div>
            <div class="nttu-ckeditor-compose min-h-[220px] rounded-md border border-slate-200 bg-white"
                 data-catalog-ckeditor-field="{{ $key }}"></div>
        </div>
    @else
        <label class="flex items-center gap-2 text-sm text-gray-500">
            <x-form-field-icon :name="$icon" :tone="$iconTone" />
            <span>
                <span x-text="text(@js($field['label']))"></span>@if (!empty($field['required'])) *@endif
            </span>
        </label>

        <template x-if="fieldReadOnly('{{ $key }}')">
            <p class="text-sm font-bold text-slate-800" x-text="fieldDisplayValue('{{ $key }}')"></p>
        </template>

        <template x-if="!fieldReadOnly('{{ $key }}')">
            @if ($type === 'select' && !empty($field['searchable']))
                <div class="relative"
                     x-data="{
                        open: false,
                        query: '',
                        panelStyle: '',
                        options: @js($field['options'] ?? []),
                        normalizeText(str) {
                            return String(str || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd');
                        },
                        get selectedLabel() {
                            const cur = String(form['{{ $key }}'] ?? '');
                            const found = this.options.find((o) => String(o.value) === cur);
                            return found ? found.label : (cur || '---');
                        },
                        get filteredOptions() {
                            const q = this.normalizeText(this.query.trim());
                            if (!q) return this.options;
                            return this.options.filter((o) => this.normalizeText(o.label).includes(q) || this.normalizeText(o.value).includes(q));
                        },
                        updatePosition() {
                            const btn = this.$refs.triggerBtn;
                            if (!btn) return;
                            const rect = btn.getBoundingClientRect();
                            const panelHeight = 270;
                            const spaceBelow = window.innerHeight - rect.bottom - 12;
                            const spaceAbove = rect.top - 12;
                            const openUp = spaceBelow < 200 && spaceAbove > spaceBelow;
                            const maxH = Math.max(160, Math.min(panelHeight, openUp ? spaceAbove : spaceBelow));
                            const top = openUp ? Math.max(8, rect.top - maxH - 4) : (rect.bottom + 4);
                            this.panelStyle = `position:fixed;left:${rect.left}px;top:${top}px;width:${rect.width}px;max-height:${maxH}px;z-index:99999;`;
                        },
                        toggleOpen() {
                            this.open = !this.open;
                            if (this.open) {
                                this.updatePosition();
                                this.$nextTick(() => {
                                    this.updatePosition();
                                    this.$refs.searchInput?.focus();
                                });
                            }
                        },
                        handleOutsideClick(e) {
                            if (!this.open) return;
                            if (this.$refs.triggerBtn?.contains(e.target)) return;
                            if (this.$refs.dropdownPanel?.contains(e.target)) return;
                            this.open = false;
                        },
                        selectOption(opt) {
                            form['{{ $key }}'] = opt.value;
                            this.open = false;
                            this.query = '';
                        },
                     }"
                     @mousedown.window="handleOutsideClick($event)"
                     @resize.window="if (open) updatePosition()"
                     @scroll.window.capture="if (open && !$refs.dropdownPanel?.contains($event.target)) updatePosition()">
                    <button type="button"
                            x-ref="triggerBtn"
                            @click="toggleOpen()"
                            class="nttu-form-control flex w-full items-center justify-between gap-2 text-left bg-white">
                        <span class="truncate" :class="!form['{{ $key }}'] ? 'text-gray-400' : 'text-gray-900'" x-text="selectedLabel"></span>
                        <svg class="h-4 w-4 shrink-0 text-gray-400 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <template x-teleport="body">
                        <div x-show="open"
                             x-cloak
                             x-ref="dropdownPanel"
                             :style="panelStyle"
                             class="flex flex-col rounded-lg border border-slate-200 bg-white shadow-2xl overflow-hidden">
                            <div class="shrink-0 border-b border-slate-100 p-2 bg-slate-50">
                                <input type="text"
                                       x-ref="searchInput"
                                       x-model="query"
                                       @keydown.escape.stop="open = false"
                                       placeholder="Nhập để tìm kiếm..."
                                       style="height: 34px; padding: 6px 10px; font-size: 13px; line-height: 1.25;"
                                       class="w-full rounded-md border border-slate-300 bg-white text-slate-800 focus:border-[var(--nttu-primary)] focus:outline-none">
                            </div>
                            <div class="min-h-0 flex-1 overflow-y-auto py-1">
                                @if (empty($field['required']))
                                    <button type="button"
                                            x-show="!query.trim()"
                                            @click="selectOption({ value: '', label: '---' })"
                                            class="flex w-full items-center justify-between px-3 py-2 text-left text-sm leading-snug text-gray-400 hover:bg-blue-50 transition">
                                        <span>---</span>
                                    </button>
                                @endif
                                <template x-if="filteredOptions.length === 0">
                                    <div class="px-3 py-2.5 text-sm text-gray-400">Không tìm thấy kết quả phù hợp.</div>
                                </template>
                                <template x-for="opt in filteredOptions" :key="'opt-{{ $key }}-' + opt.value">
                                    <button type="button"
                                            @click="selectOption(opt)"
                                            class="flex w-full items-center justify-between px-3 py-2 text-left text-sm leading-snug hover:bg-blue-50 transition"
                                            :class="String(form['{{ $key }}'] ?? '') === String(opt.value) ? 'bg-blue-50 font-semibold text-blue-700' : 'text-gray-700'">
                                        <span class="truncate" x-text="opt.label"></span>
                                        <span x-show="String(form['{{ $key }}'] ?? '') === String(opt.value)" class="text-blue-600 ml-2 shrink-0">✓</span>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
            @elseif ($type === 'select')
                <select class="nttu-form-control"
                        x-model="form['{{ $key }}']"
                        @if (!empty($field['required'])) required @endif>
                    @if (empty($field['required']))
                        <option value="">---</option>
                    @endif
                    @foreach ($field['options'] ?? [] as $option)
                        <option value="{{ $option['value'] }}" class="i18n-auto">{{ $option['label'] }}</option>
                    @endforeach
                </select>
            @elseif ($type === 'number')
                <input type="number" class="nttu-form-control"
                       x-model="form['{{ $key }}']"
                       @if (!empty($field['required'])) required @endif
                       @if(!empty($field['placeholder'])) placeholder="{{ $field['placeholder'] }}" @endif>
            @elseif ($type === 'date')
                <input type="date" class="nttu-form-control"
                       x-model="form['{{ $key }}']"
                       @if (!empty($field['required'])) required @endif>
            @elseif ($type === 'password')
                <input type="password" class="nttu-form-control"
                       x-model="form['{{ $key }}']" autocomplete="new-password">
            @elseif ($type === 'textarea')
                <textarea rows="{{ $field['rows'] ?? 2 }}" class="nttu-form-control min-h-[4.5rem]"
                          x-model="form['{{ $key }}']"
                          @if (!empty($field['required'])) required @endif
                          @if(!empty($field['placeholder'])) placeholder="{{ $field['placeholder'] }}" @endif></textarea>
            @else
                <input type="{{ $type === 'email' ? 'email' : 'text' }}"
                       class="nttu-form-control"
                       x-model="form['{{ $key }}']"
                       @if (!empty($field['required'])) required @endif
                       @if(!empty($field['placeholder'])) placeholder="{{ $field['placeholder'] }}" @endif>
            @endif
        </template>
    @endif
</div>
