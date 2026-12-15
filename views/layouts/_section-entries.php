<?php /** @var yii\web\View $this */ ?>

    <div>

        <!-- ─────────── Ностро-банк не выбран ─────────── -->
        <div v-if="!selectedPool" class="empty-pool">
            <i class="fas fa-hand-point-left"></i>
            <p>Выберите ностро-банк в панели слева</p>
        </div>

        <div v-else>

            <!-- ТУЛБАР -->
            <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;margin-bottom:14px">
                <div style="display:flex;align-items:center;gap:8px">
                    <span class="pool-title">{{ selectedPool.name }}</span>
                    <span class="pool-tag">{{ selectedCategory ? selectedCategory.name : '' }}</span>
                    <span v-if="entriesTotal > 0" style="font-size:11px;color:#9ca3af;margin-left:2px">
                    {{ entriesTotal.toLocaleString() }} {{ recordText(entriesTotal) }}
                </span>
                </div>
                <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
                    <button class="toolbar-btn outline" @click="toggleFiltersPanel"
                            :style="(filtersOpen || activeFilterCount() > 0) ? 'border-color:#6366f1;color:#6366f1' : ''">
                        <i class="fas fa-filter"></i>Фильтры
                        <span v-if="activeFilterCount() > 0"
                              style="background:#6366f1;color:#fff;border-radius:10px;padding:0 6px;font-size:10px;margin-left:2px">
                        {{ activeFilterCount() }}
                    </span>
                    </button>
                    <button v-if="activeFilterCount() > 0" class="toolbar-btn outline" @click="clearAllFilters"
                            style="border-color:#ef4444;color:#ef4444">
                        <i class="fas fa-times"></i>Сбросить фильтры
                    </button>
                    <button class="toolbar-btn outline" @click="resetSorting" title="Вернуть сортировку по умолчанию">
                        <i class="fas fa-sort-amount-down-alt"></i>Сбросить сортировку
                    </button>
                    <button class="toolbar-btn outline" @click="showAddEntryModal()">
                        <i class="fas fa-plus"></i>Добавить запись
                    </button>
                    <?php if (Yii::$app->user->can(\app\models\User::ROLE_ADMIN)): ?>
                    <button class="toolbar-btn outline" @click="loadMatchingRules(); _showModal('rulesListModal')">
                        <i class="fas fa-sliders-h"></i>Правила
                    </button>
                    <?php endif; ?>
                    <button class="toolbar-btn primary" :disabled="autoMatchRunning || entryDeleteRunning" @click="runAutoMatch(null)">
                        <i :class="autoMatchRunning ? 'fas fa-spinner fa-spin' : 'fas fa-magic'"></i>
                        <template v-if="autoMatchRunning && autoMatchProgress">
                            {{ autoMatchProgress.percent }}% (пар: {{ autoMatchProgress.total_matched }})
                        </template>
                        <template v-else-if="autoMatchRunning">Запуск...</template>
                        <template v-else>Автоквитование</template>
                    </button>
                    <button v-if="autoMatchRunning" class="toolbar-btn outline" @click="cancelAutoMatch()" title="Остановить автоквитование">
                        <i class="fas fa-stop"></i>Стоп
                    </button>
                    <button class="toolbar-btn success" :disabled="!hasSelection" :title="matchValidity.reason" @click="matchSelected">
                        <i class="fas fa-link"></i>
                        Сквитовать{{ selectedIds.length > 0 ? ' (' + selectedIds.length + ')' : '' }}
                    </button>
                    <button class="toolbar-btn danger-soft" :disabled="!canUnmatchSelection" @click="unmatchSelected">
                        <i :class="unmatchRunning ? 'fas fa-spinner fa-spin' : 'fas fa-unlink'"></i>Расквитовать
                    </button>
                    <span v-if="selectionLoading" style="font-size:12px;color:#6366f1"><i class="fas fa-spinner fa-spin"></i> Выделение всех записей…</span>
                    <button class="toolbar-btn danger-soft" v-if="selectedIds.length > 0 || selectionLoading" :disabled="unmatchRunning || entryDeleteRunning" @click="clearSelection">
                        <i class="fas fa-times"></i>Сбросить
                    </button>
                    <button type="button" class="toolbar-btn outline" @click="exportLoadedTable('entries')"
                            :disabled="exportExcelRunning || entriesLoading || entriesLoadingMore || selectionLoading || !selectedIds.length"
                            title="Выгрузить отмеченные записи с видимыми столбцами в текущем порядке сортировки">
                        <i :class="exportExcelRunning ? 'fas fa-spinner fa-spin' : 'fas fa-file-excel'"></i>В Excel
                    </button>
                    <button type="button" class="toolbar-btn danger-soft" @click="deleteSelectedEntries"
                            :disabled="entryDeleteRunning || unmatchRunning || autoMatchRunning || entriesLoading || entriesLoadingMore || selectionLoading || !selectedIds.length"
                            title="Удалить отмеченные записи">
                        <i :class="entryDeleteRunning ? 'fas fa-spinner fa-spin' : 'fas fa-trash'"></i>Удалить выбранные
                    </button>
                    <!-- Кнопка управления колонками -->
                    <div style="position:relative">
                        <button class="toolbar-btn outline" @click="toggleColsDropdown" data-col-toggle
                                :style="showColsDropdown ? 'border-color:#6366f1;color:#6366f1' : ''">
                            <i class="fas fa-columns"></i>Столбцы
                        </button>
                        <div v-if="showColsDropdown" class="col-mgr-dropdown">
                            <div class="col-mgr-title">Видимые столбцы</div>
                            <label v-for="col in tableColumns" :key="col.key" class="col-mgr-item">
                                <input type="checkbox" v-model="col.visible">
                                {{ col.label }}
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ПРОГРЕСС АВТОКВИТОВАНИЯ -->
            <div v-if="autoMatchProgress && autoMatchRunning" class="auto-match-progress-bar">
                <div class="d-flex align-items-center justify-content-between mb-1">
                    <small class="text-muted">
                        <i :class="autoMatchProgress.phase === 'searching' ? 'fas fa-search me-1' : 'fas fa-cog fa-spin me-1'"></i>
                        <template v-if="autoMatchProgress.phase === 'searching'">
                            Поиск пар: <b>{{ autoMatchProgress.current_rule_name }}</b>
                        </template>
                        <template v-else>
                            Квитование: <b>{{ autoMatchProgress.current_rule_name }}</b>
                        </template>
                    </small>
                    <small class="fw-bold">{{ autoMatchProgress.percent }}%</small>
                </div>
                <div class="progress" style="height:6px">
                    <div class="progress-bar bg-primary progress-bar-striped progress-bar-animated"
                         :style="{ width: autoMatchProgress.percent + '%' }">
                    </div>
                </div>
                <div class="d-flex align-items-center justify-content-between mt-1">
                    <small class="text-muted">
                        Сквитовано пар: <b>{{ autoMatchProgress.total_matched }}</b>
                        · осталось ≈ <b>{{ autoMatchProgress.remaining_unmatched }}</b> зап.
                    </small>
                    <small class="text-muted">
                        <i class="far fa-clock me-1"></i>осталось: {{ autoMatchProgress.eta_text }}
                    </small>
                </div>
                <div v-if="autoMatchProgress.step_results && autoMatchProgress.step_results.length" class="mt-1">
                    <small v-for="sr in autoMatchProgress.step_results" :key="sr.rule_id" class="d-block text-muted" style="font-size:11px">
                        <i :class="sr.matched > 0 ? 'fas fa-check text-success' : 'fas fa-minus text-secondary'" class="me-1"></i>
                        {{ sr.rule_name }}: <b>{{ sr.matched }}</b> пар
                        <span v-if="sr.error" class="text-danger ms-1">⚠ {{ sr.error }}</span>
                    </small>
                </div>
            </div>

            <?= $this->render("//partials/_entries-filters") ?>

            <!-- ПАНЕЛЬ ИТОГОВ -->
            <div v-if="selectionSummary && selectedIds.length > 0" class="summary-bar"
                 :class="summaryBalanced ? 'balanced' : 'unbalanced'"
                 style="margin-bottom:14px">
            <span class="summary-item">
                <i class="fas fa-check-square" style="color:#6366f1"></i>
                <strong>{{ selectedIds.length }}</strong> выбрано
            </span>
                <!-- NRE: L/S показываются как NET (Debit - Credit) -->
                <template v-if="userSection !== 'INV'">
                        <span class="summary-sep">|</span>
                        <span class="summary-item">
                            <span class="mono" style="color:#6366f1">L:</span>
                            <strong class="mono">{{ formatAmount(selectionSummary.sum_ledger, selectionSummary.currency) }}</strong>
                            <span style="font-size:10px;color:#9ca3af">({{ selectionSummary.cnt_ledger }})</span>
                        </span>
                        <span class="summary-sep">|</span>
                        <span class="summary-item">
                            <span class="mono" style="color:#0284c7">S:</span>
                            <strong class="mono">{{ formatAmount(selectionSummary.sum_statement, selectionSummary.currency) }}</strong>
                            <span style="font-size:10px;color:#9ca3af">({{ selectionSummary.cnt_statement }})</span>
                        </span>
                </template>
                <!-- INV: показываем D / C -->
                <template v-else>
                    <span class="summary-sep">|</span>
                    <span class="summary-item">
                        <span class="mono" style="color:#ef4444">D:</span>
                        <strong class="mono">{{ formatAmount(selectionSummary.sum_debit, selectionSummary.currency) }}</strong>
                    </span>
                    <span class="summary-sep">|</span>
                    <span class="summary-item">
                        <span class="mono" style="color:#10b981">C:</span>
                        <strong class="mono">{{ formatAmount(selectionSummary.sum_credit, selectionSummary.currency) }}</strong>
                    </span>
                </template>
                <span class="summary-sep">|</span>
                <span class="summary-item" :style="summaryBalanced ?
                   'color:#059669;font-weight:700' : 'color:#d97706;font-weight:700'">
                <i :class="summaryBalanced ? 'fas fa-check-circle' : 'fas fa-exclamation-triangle'"></i>
                Разница: <span style="font-family:monospace">{{ formatAmount(summaryDiff, selectionSummary.currency) }}</span>
                <span v-if="summaryBalanced" style="font-weight:500;margin-left:4px">— готово!</span>
                <span v-else style="font-weight:500;margin-left:4px">— квитование недоступно</span>
            </span>
            </div>

            <!-- ТАБЛИЦА -->
            <div class="table-card">
                <div v-if="entriesLoading" style="display:flex;justify-content:center;align-items:center;height:200px">
                    <div class="spinner-border" style="color:#6366f1"></div>
                </div>
                <div v-else-if="entries.length === 0" class="empty-pool" style="padding:60px">
                    <i class="fas fa-inbox"></i>
                    <p>Нет записей</p>
                    <button class="toolbar-btn success" @click="showAddEntryModal()" style="margin-top:12px">
                        <i class="fas fa-plus"></i>Добавить первую
                    </button>
                </div>
                <div v-else class="table-scroll-wrap" @scroll="onTableScroll">
                    <table class="entries-table" data-excel-table>
                        <thead>
                        <tr>
                            <th data-excel-ignore class="entries-select-cell">
                                <label class="entries-select-label" title="Выделить все записи по текущему фильтру, включая незагруженные">
                                    <input type="checkbox"
                                           aria-label="Выделить все записи"
                                           :disabled="entriesLoading || selectionLoading || unmatchRunning || entryDeleteRunning"
                                           :checked="allEntriesSelected"
                                           :indeterminate.prop="someSelected"
                                           @change="toggleSelectAll($event.target.checked)">
                                </label>
                            </th>
                            <th data-excel-field="id" v-show="tblColVisible('id')" class="th-sort th-resizable" @click="sortBy('id')"
                                :style="{width: colByKey('id').width+'px', minWidth: colByKey('id').width+'px'}">
                                <span>ID</span> <i :class="sortIcon('id')"></i>
                                <div class="col-resize-handle" @mousedown.stop.prevent="startColResize($event, colByKey('id'))" @click.stop></div>
                            </th>
                            <th data-excel-field="account_id" v-show="tblColVisible('account_id')" class="th-sort th-resizable" @click="sortBy('account_id')"
                                :style="{width: colByKey('account_id').width+'px', minWidth: colByKey('account_id').width+'px'}">
                                <span>Счёт</span> <i :class="sortIcon('account_id')"></i>
                                <div class="col-resize-handle" @mousedown.stop.prevent="startColResize($event, colByKey('account_id'))" @click.stop></div>
                            </th>
                            <th data-excel-field="match_id" v-show="tblColVisible('match_id')" class="th-sort th-resizable" @click="sortBy('match_id')"
                                :style="{width: colByKey('match_id').width+'px', minWidth: colByKey('match_id').width+'px'}">
                                <span>Match ID</span> <i :class="sortIcon('match_id')"></i>
                                <div class="col-resize-handle" @mousedown.stop.prevent="startColResize($event, colByKey('match_id'))" @click.stop></div>
                            </th>
                            <th data-excel-field="ls" v-show="tblColVisible('ls')" class="th-sort th-resizable" @click="sortBy('ls')"
                                :style="{width: colByKey('ls').width+'px', minWidth: colByKey('ls').width+'px'}">
                                <span>L/S</span> <i :class="sortIcon('ls')"></i>
                                <div class="col-resize-handle" @mousedown.stop.prevent="startColResize($event, colByKey('ls'))" @click.stop></div>
                            </th>
                            <th data-excel-field="dc" v-show="tblColVisible('dc')" class="th-sort th-resizable" @click="sortBy('dc')"
                                :style="{width: colByKey('dc').width+'px', minWidth: colByKey('dc').width+'px'}">
                                <span>D/C</span> <i :class="sortIcon('dc')"></i>
                                <div class="col-resize-handle" @mousedown.stop.prevent="startColResize($event, colByKey('dc'))" @click.stop></div>
                            </th>
                            <th data-excel-field="amount" v-show="tblColVisible('amount')" data-excel-type="decimal" class="th-sort th-resizable" @click="sortBy('amount')"
                                :style="{width: colByKey('amount').width+'px', minWidth: colByKey('amount').width+'px', textAlign:'right'}">
                                <span>Сумма</span> <i :class="sortIcon('amount')"></i>
                                <div class="col-resize-handle" @mousedown.stop.prevent="startColResize($event, colByKey('amount'))" @click.stop></div>
                            </th>
                            <th data-excel-field="currency" v-show="tblColVisible('currency')" class="th-sort th-resizable" @click="sortBy('currency')"
                                :style="{width: colByKey('currency').width+'px', minWidth: colByKey('currency').width+'px'}">
                                <span>Вал.</span> <i :class="sortIcon('currency')"></i>
                                <div class="col-resize-handle" @mousedown.stop.prevent="startColResize($event, colByKey('currency'))" @click.stop></div>
                            </th>
                            <th data-excel-field="value_date" v-show="tblColVisible('value_date')" class="th-sort th-resizable" @click="sortBy('value_date')"
                                :style="{width: colByKey('value_date').width+'px', minWidth: colByKey('value_date').width+'px'}">
                                <span>Value Date</span> <i :class="sortIcon('value_date')"></i>
                                <div class="col-resize-handle" @mousedown.stop.prevent="startColResize($event, colByKey('value_date'))" @click.stop></div>
                            </th>
                            <th data-excel-field="post_date" v-show="tblColVisible('post_date')" class="th-sort th-resizable" @click="sortBy('post_date')"
                                :style="{width: colByKey('post_date').width+'px', minWidth: colByKey('post_date').width+'px'}">
                                <span>Post Date</span> <i :class="sortIcon('post_date')"></i>
                                <div class="col-resize-handle" @mousedown.stop.prevent="startColResize($event, colByKey('post_date'))" @click.stop></div>
                            </th>
                            <th data-excel-field="instruction_id" v-show="tblColVisible('instruction_id')" class="th-sort th-resizable" @click="sortBy('instruction_id')"
                                :style="{width: colByKey('instruction_id').width+'px', minWidth: colByKey('instruction_id').width+'px'}">
                                <span>Instr.ID</span> <i :class="sortIcon('instruction_id')"></i>
                                <div class="col-resize-handle" @mousedown.stop.prevent="startColResize($event, colByKey('instruction_id'))" @click.stop></div>
                            </th>
                            <th data-excel-field="end_to_end_id" v-show="tblColVisible('end_to_end_id')" class="th-sort th-resizable" @click="sortBy('end_to_end_id')"
                                :style="{width: colByKey('end_to_end_id').width+'px', minWidth: colByKey('end_to_end_id').width+'px'}">
                                <span>E2E ID</span> <i :class="sortIcon('end_to_end_id')"></i>
                                <div class="col-resize-handle" @mousedown.stop.prevent="startColResize($event, colByKey('end_to_end_id'))" @click.stop></div>
                            </th>
                            <th data-excel-field="transaction_id" v-show="tblColVisible('transaction_id')" class="th-sort th-resizable" @click="sortBy('transaction_id')"
                                :style="{width: colByKey('transaction_id').width+'px', minWidth: colByKey('transaction_id').width+'px'}">
                                <span>Txn ID</span> <i :class="sortIcon('transaction_id')"></i>
                                <div class="col-resize-handle" @mousedown.stop.prevent="startColResize($event, colByKey('transaction_id'))" @click.stop></div>
                            </th>
                            <th data-excel-field="message_id" v-show="tblColVisible('message_id')" class="th-sort th-resizable" @click="sortBy('message_id')"
                                :style="{width: colByKey('message_id').width+'px', minWidth: colByKey('message_id').width+'px'}">
                                <span>Msg ID</span> <i :class="sortIcon('message_id')"></i>
                                <div class="col-resize-handle" @mousedown.stop.prevent="startColResize($event, colByKey('message_id'))" @click.stop></div>
                            </th>
                            <th data-excel-field="other_id" v-show="tblColVisible('other_id')" class="th-sort th-resizable" @click="sortBy('other_id')"
                                :style="{width: colByKey('other_id').width+'px', minWidth: colByKey('other_id').width+'px'}">
                                <span>Other ID</span> <i :class="sortIcon('other_id')"></i>
                                <div class="col-resize-handle" @mousedown.stop.prevent="startColResize($event, colByKey('other_id'))" @click.stop></div>
                            </th>
                            <th data-excel-field="comment" v-show="tblColVisible('comment')" class="th-sort th-resizable" @click="sortBy('comment')"
                                :style="{width: colByKey('comment').width+'px', minWidth: colByKey('comment').width+'px'}">
                                <span>Комментарий</span> <i :class="sortIcon('comment')"></i>
                                <div class="col-resize-handle" @mousedown.stop.prevent="startColResize($event, colByKey('comment'))" @click.stop></div>
                            </th>
                            <th data-excel-field="match_status" v-show="tblColVisible('match_status')" class="th-sort th-resizable" @click="sortBy('match_status')"
                                :style="{width: colByKey('match_status').width+'px', minWidth: colByKey('match_status').width+'px'}">
                                <span>Статус</span> <i :class="sortIcon('match_status')"></i>
                                <div class="col-resize-handle" @mousedown.stop.prevent="startColResize($event, colByKey('match_status'))" @click.stop></div>
                            </th>
                            <th data-excel-ignore style="width:90px;min-width:90px;text-align:right;padding-right:14px">
                                <i class="fas fa-cog" style="opacity:.3"></i>
                            </th>
                        </tr>
                        </thead>
                        <tbody>
                        <tr v-for="entry in entries" :key="entry.id" data-excel-row :data-excel-id="entry.id"
                            :class="{'entry-selected':isSelected(entry.id),'entry-matched':!isSelected(entry.id)&&entry.match_status==='M'}">

                            <td class="entries-select-cell">
                                <label class="entries-select-label">
                                    <input type="checkbox"
                                           :aria-label="'Выделить запись ' + entry.id"
                                           :disabled="selectionLoading || unmatchRunning || entryDeleteRunning"
                                           :checked="isSelected(entry.id)"
                                           @change="toggleEntrySelection(entry.id)">
                                </label>
                            </td>

                            <td v-show="tblColVisible('id')" style="font-size:11px;color:#9ca3af;font-family:monospace">{{ entry.id }}</td>

                            <td v-show="tblColVisible('account_id')" style="min-width:110px">
                                <span style="font-size:12px;font-weight:600;color:#374151">{{ entry.account_name || '—' }}</span>
                                <span v-if="entry.account_is_suspense" class="badge-suspense"
                                      style="margin-left:4px;font-size:9px;padding:1px 5px">S</span>
                            </td>

                            <td v-show="tblColVisible('match_id')">
                            <span v-if="entry.match_id" class="match-id-badge"
                                  @click="showMatchGroup(entry.match_id)" title="Посмотреть сквитованную пару">
                                <i class="fas fa-link" style="font-size:8px"></i>{{ entry.match_id }}
                            </span>
                                <span v-else style="color:#d1d5db;font-size:11px">—</span>
                            </td>

                            <td v-show="tblColVisible('ls')">
                                <span :class="entry.ls==='L'?'badge-ls-l':'badge-ls-s'">{{ entry.ls }}</span>
                            </td>
                            <td v-show="tblColVisible('dc')">
                            <span :class="entry.dc==='Debit'?'badge-debit':'badge-credit'">
                                {{ entry.dc==='Debit'?'D':'C' }}
                            </span>
                            </td>
                            <td v-show="tblColVisible('amount')" style="text-align:right;font-family:monospace;font-weight:600;color:#1a202c;white-space:nowrap">
                                {{ formatAmount(entry.amount, entry.currency) }}
                            </td>
                            <td v-show="tblColVisible('currency')"><span style="font-size:11px;color:#6b7280;font-weight:700">{{ entry.currency }}</span></td>
                            <td v-show="tblColVisible('value_date')" style="white-space:nowrap;font-size:12px">{{ fmtDate(entry.value_date) }}</td>
                            <td v-show="tblColVisible('post_date')" style="white-space:nowrap;font-size:12px">{{ fmtDate(entry.post_date) }}</td>

                            <td v-show="tblColVisible('instruction_id')" class="td-mono-truncate" :title="entry.instruction_id">{{ entry.instruction_id||'—' }}</td>
                            <td v-show="tblColVisible('end_to_end_id')" class="td-mono-truncate" :title="entry.end_to_end_id">{{ entry.end_to_end_id||'—' }}</td>
                            <td v-show="tblColVisible('transaction_id')" class="td-mono-truncate" :title="entry.transaction_id">{{ entry.transaction_id||'—' }}</td>
                            <td v-show="tblColVisible('message_id')" class="td-mono-truncate" :title="entry.message_id">{{ entry.message_id||'—' }}</td>
                            <td v-show="tblColVisible('other_id')" class="td-mono-truncate" :title="entry.other_id">{{ entry.other_id||'—' }}</td>

                            <td v-show="tblColVisible('comment')" style="min-width:110px">
                            <span v-if="editingCommentId!==entry.id"
                                  @dblclick="startEditComment(entry)"
                                  class="comment-inline" :class="{'has-value':entry.comment}"
                                  :title="entry.comment?'Двойной клик — редактировать':''">
                                {{ entry.comment||'—' }}
                            </span>
                                <div v-else style="display:flex;gap:3px;min-width:140px">
                                    <input type="text"
                                           style="flex:1;font-size:11px;padding:3px 7px;border:1.5px solid #6366f1;
                                              border-radius:6px;font-family:monospace;outline:none;
                                              box-shadow:0 0 0 3px rgba(99,102,241,.1)"
                                           v-model="editingCommentValue" maxlength="40"
                                           @keyup.enter="saveComment(entry)"
                                           @keyup.esc="cancelEditComment">
                                    <button class="row-btn edit" @click="saveComment(entry)" title="Сохранить">
                                        <i class="fas fa-check"></i>
                                    </button>
                                    <button class="row-btn delete" @click="cancelEditComment" title="Отмена">
                                        <i class="fas fa-times"></i>
                                    </button>
                                </div>
                            </td>

                            <td v-show="tblColVisible('match_status')">
                            <span :class="entry.match_status==='M'?'status-badge status-matched':
                                          entry.match_status==='I'?'status-badge status-ignored':
                                          'status-badge status-waiting'">
                                {{ entry.match_status==='M'?'Сквит.':entry.match_status==='I'?'Игнор':'Ожидает' }}
                            </span>
                            </td>

                            <td style="text-align:right;padding-right:8px">
                                <div style="display:flex;gap:3px;justify-content:flex-end">
                                    <button class="row-btn info" @click="openEntryDetail(entry)" title="Подробнее">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                    <button class="row-btn history" @click="showHistory(entry)" title="История изменений">
                                        <i class="fas fa-history"></i>
                                    </button>
                                    <button v-if="entry.match_status!=='M'" class="row-btn edit" @click="editEntry(entry)" title="Редактировать">
                                        <i class="fas fa-pen"></i>
                                    </button>
                                    <button v-else class="row-btn edit" @click="editEntryComment(entry)" title="Изменить комментарий">
                                        <i class="fas fa-comment"></i>
                                    </button>
                                    <button class="row-btn unlink" v-if="entry.match_status==='M'"
                                            @click="unmatchEntry(entry.match_id)" title="Расквитовать">
                                        <i class="fas fa-unlink"></i>
                                    </button>
                                    <div v-if="entry.match_status!=='M'" class="row-actions-dropdown">
                                        <button class="row-btn more" @click.stop="toggleRowMenu('entry', entry.id, $event)" title="Ещё">
                                            <i class="fas fa-ellipsis-v"></i>
                                        </button>
                                        <div v-if="openRowMenu==='entry-'+entry.id" class="row-actions-menu" :style="rowMenuStyle">
                                            <button class="row-actions-menu-item danger" @click.stop="deleteEntry(entry); openRowMenu=null">
                                                <i class="fas fa-trash"></i> Удалить
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </td>
                        </tr>

                        <tr v-if="entriesLoadingMore">
                            <td colspan="18" style="text-align:center;padding:16px">
                                <div class="spinner-border spinner-border-sm"
                                     style="color:#6366f1;width:18px;height:18px;border-width:2px"></div>
                                <span style="margin-left:8px;font-size:12px;color:#9ca3af">Загрузка...</span>
                            </td>
                        </tr>
                        <tr v-if="!hasMoreEntries&&entries.length>0&&!entriesLoading">
                            <td colspan="18" style="text-align:center;padding:12px;font-size:11px;
                                               color:#c4c9d6;border-top:1px solid #f4f5f8">
                                <i class="fas fa-check-circle me-1"></i>
                                Все {{ entriesTotal.toLocaleString() }} {{ recordText(entriesTotal) }} загружены
                            </td>
                        </tr>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>

    </div>

    <?= $this->render("//partials/_entries-detail-modal") ?>
