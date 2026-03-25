/**
 * SubscriptionPro Pro - Components Module
 * Version: 1.2.0
 */

(function($) {
    'use strict';

    // Check if jQuery is available
    if (typeof $ === 'undefined') {
        console.error('SubscriptionPro Components: jQuery not found or $ is not available');
        return;
    }

    window.SubscriptionProComponents = window.SubscriptionProComponents || {};

    // ==================== Tabs Component ====================
    window.SubscriptionProComponents.initializeTabs = function(instance) {
        if (!$ || !$('.subscriptionpro-tabs').length) return;
        
        $('.subscriptionpro-tabs').each((index, element) => {
            const $tabs = $(element);
            const activeTab = $tabs.find('.subscriptionpro-tab-nav-item.subscriptionpro-tab-active').first();
            
            if (activeTab.length) {
                const tabId = activeTab.find('.subscriptionpro-tab-nav-link').data('tab');
                // tabId may be 0 (integer) — use explicit null check, NOT if(tabId)
                if (tabId !== null && tabId !== undefined && tabId !== '') {
                    window.SubscriptionProComponents.showTab(instance, $tabs, tabId);
                }
            } else {
                const firstTab = $tabs.find('.subscriptionpro-tab-nav-item:first');
                if (firstTab.length) {
                    const tabId = firstTab.find('.subscriptionpro-tab-nav-link').data('tab');
                    if (tabId !== null && tabId !== undefined && tabId !== '') {
                        window.SubscriptionProComponents.showTab(instance, $tabs, tabId);
                    }
                }
            }
        });
    };

    window.SubscriptionProComponents.showTab = function(instance, $tabs, tabId) {
        // NOTE: tabId can legitimately be 0 (integer) when PHP uses indexed arrays
        // for tab keys. Use explicit null check — never !tabId — to avoid treating
        // 0 as "no tab", which would make the first tab permanently unclickable.
        if (!$tabs || !$tabs.length || tabId === null || tabId === undefined || tabId === '') return;

        $tabs.find('.subscriptionpro-tab-nav-item').removeClass('subscriptionpro-tab-active');
        $tabs.find('.subscriptionpro-tab-nav-link[data-tab]').filter(function() {
            return $(this).data('tab') == tabId; // use == for loose match (string vs number)
        }).closest('.subscriptionpro-tab-nav-item').addClass('subscriptionpro-tab-active');

        $tabs.find('.subscriptionpro-tab-pane').removeClass('subscriptionpro-tab-active');

        // Safe jQuery selector: escape special characters in ID
        let $tabContent;
        try {
            // First try by ID attribute (most common case)
            $tabContent = $tabs.find('[id="' + tabId + '"]');
            if (!$tabContent.length) {
                // Fallback: search globally (for legacy layouts where pane is outside the tabs wrapper)
                $tabContent = $('[id="' + tabId + '"]');
            }
        } catch(e) {
            console.warn('SubscriptionPro: Invalid tab ID selector:', tabId, e);
            $tabContent = $();
        }

        if ($tabContent.length) {
            $tabContent.addClass('subscriptionpro-tab-active');
            $tabs.trigger('subscriptionpro:tab:changed', [tabId]);
            window.SubscriptionProComponents.initializeTabComponents(instance, $tabContent);
        } else {
            console.warn('SubscriptionPro: Tab content not found for tab ID:', tabId);
            $tabs.trigger('subscriptionpro:tab:changed', [tabId]);
        }
    };

    window.SubscriptionProComponents.initializeTabComponents = function(instance, $tab) {
        if (!$tab || !$tab.length) return;
        
        // Check if methods exist before calling
        if (window.SubscriptionProComponents.initializeCharts) {
            window.SubscriptionProComponents.initializeCharts(instance, $tab);
        }
        
        if (window.SubscriptionProComponents.initializeDataTables) {
            window.SubscriptionProComponents.initializeDataTables(instance, $tab);
        }
        
        if (window.SubscriptionProComponents.initializeProgressBars) {
            window.SubscriptionProComponents.initializeProgressBars($tab);
        }
    };

    window.SubscriptionProComponents.handleTabClick = function(instance, e) {
        e.preventDefault();
        
        const $link = $(e.currentTarget);
        if (!$link || !$link.length) return;
        
        const $tabs = $link.closest('.subscriptionpro-tabs');
        const tabId = $link.data('tab');
        
        // tabId can be 0 (integer) — do NOT use !tabId falsy check here
        if (tabId === null || tabId === undefined || tabId === '') {
            console.warn('SubscriptionPro: Tab click missing data-tab attribute');
            return;
        }
        
        window.SubscriptionProComponents.showTab(instance, $tabs, tabId);
    };

    // ==================== Accordion Component ====================
    window.SubscriptionProComponents.initializeAccordions = function() {
        $('.subscriptionpro-accordion-panel').each((index, element) => {
            const $panel = $(element);
            const isActive = $panel.hasClass('active');
            
            if (isActive) {
                $panel.find('.subscriptionpro-accordion-content').show();
            } else {
                $panel.find('.subscriptionpro-accordion-content').hide();
            }
        });
    };

    window.SubscriptionProComponents.handleAccordionClick = function(e) {
        e.preventDefault();
        
        const $header = $(e.currentTarget);
        if (!$header || !$header.length) return;
        
        const $panel = $header.closest('.subscriptionpro-accordion-panel');
        const $content = $panel.find('.subscriptionpro-accordion-content');
        
        if ($panel.hasClass('active')) {
            $content.slideUp(300, () => {
                $panel.removeClass('active');
            });
        } else {
            $content.slideDown(300, () => {
                $panel.addClass('active');
            });
        }
    };

    // ==================== Slider Component ====================
    window.SubscriptionProComponents.initializeSliders = function() {
        $('.subscriptionpro-slider').each((index, element) => {
            const $slider = $(element);
            const $value = $slider.siblings('.subscriptionpro-slider-value');
            
            if ($value.length) {
                $value.text($slider.val());
            }
        });
    };

    window.SubscriptionProComponents.handleSliderInput = function(e) {
        const $slider = $(e.currentTarget);
        if (!$slider || !$slider.length) return;
        
        const $value = $slider.siblings('.subscriptionpro-slider-value');
        const value = $slider.val();
        
        if ($value.length) {
            $value.text(value);
        }
        
        $slider.trigger('subscriptionpro:slider:changed', [value]);
    };

    // ==================== Toggle Component ====================
    window.SubscriptionProComponents.handleToggleChange = function(e) {
        const $toggle = $(e.currentTarget);
        if (!$toggle || !$toggle.length) return;
        
        const $container = $toggle.closest('.subscriptionpro-toggle');
        const isChecked = $toggle.is(':checked');
        
        $container.toggleClass('active', isChecked);
        $toggle.trigger('subscriptionpro:toggle:changed', [isChecked]);
    };

    // ==================== Color Picker Component ====================
    window.SubscriptionProComponents.initializeColorPickers = function() {
        if (typeof wp !== 'undefined' && wp.wpColorPicker && $.fn && $.fn.wpColorPicker) {
            $('.subscriptionpro-color-field').each(function() {
                const $this = $(this);
                if (!$this.data('wp-color-picker-initialized')) {
                    try {
                        $this.wpColorPicker({
                            change: function(event, ui) {
                                $(this).trigger('subscriptionpro:color:changed', [ui.color.toString()]);
                            }
                        }).data('wp-color-picker-initialized', true);
                    } catch (error) {
                        console.warn('Color picker initialization error:', error);
                    }
                }
            });
        }
    };

    // ==================== Icon Selector Component ====================
    window.SubscriptionProComponents.handleIconSelect = function(e) {
        e.preventDefault();
        
        const $item = $(e.currentTarget);
        if (!$item || !$item.length) return;
        
        const $selector = $item.closest('.subscriptionpro-icon-selector');
        const $input = $selector.find('input[type="hidden"]');
        const icon = $item.data('icon');
        
        if (!icon) {
            console.warn('Icon item missing data-icon attribute');
            return;
        }
        
        $selector.find('.subscriptionpro-icon-item').removeClass('subscriptionpro-icon-selected');
        $item.addClass('subscriptionpro-icon-selected');
        $input.val(icon).trigger('change');
        
        $selector.trigger('subscriptionpro:icon:selected', [icon]);
    };

    // ==================== Upload Component ====================
    window.SubscriptionProComponents.handleUploadClick = function(e, instance) {
        e.preventDefault();
        
        const $button = $(e.currentTarget);
        if (!$button || !$button.length || !instance) return;
        
        const $uploader = $button.closest('.subscriptionpro-uploader');
        const $input = $uploader.find('input[type="hidden"]');
        const multiple = $button.data('multiple') === true || $button.data('multiple') === 'true';
        const fileTypes = $button.data('file-types') || '*';
        
        if (typeof wp === 'undefined' || !wp.media) {
            if (instance.showMessage) {
                instance.showMessage('WordPress media library not available', 'error');
            } else {
                alert('WordPress media library not available');
            }
            return;
        }
        
        try {
            const frame = wp.media({
                title: 'Select File',
                multiple: multiple,
                library: {
                    type: fileTypes === '*' ? '' : fileTypes.split(',')
                },
                button: {
                    text: 'Select'
                }
            });
            
            frame.on('select', () => {
                const attachments = frame.state().get('selection').toJSON();
                window.SubscriptionProComponents.handleUploadSelection(attachments, $uploader, $input, instance);
            });
            
            frame.open();
        } catch (error) {
            console.error('Media frame error:', error);
            if (instance.showMessage) {
                instance.showMessage('Error opening media library', 'error');
            }
        }
    };

    window.SubscriptionProComponents.handleUploadSelection = function(attachments, $uploader, $input, instance) {
        if (!attachments || attachments.length === 0) return;
        
        const attachment = attachments[0];
        $input.val(attachment.id).trigger('change');
        
        const $preview = $uploader.find('.subscriptionpro-upload-preview');
        let previewHtml = '';
        
        if (attachment.type === 'image') {
            previewHtml = `<img src="${attachment.url}" alt="${attachment.alt || ''}" style="max-width: 100%; max-height: 150px;">`;
        } else {
            previewHtml = `
                <div class="subscriptionpro-file-info">
                    <span class="dashicons dashicons-media-document"></span>
                    <span>${attachment.filename || 'File'}</span>
                </div>
            `;
        }
        
        $preview.html(previewHtml);
        $uploader.find('.subscriptionpro-remove-button').show();
        
        $uploader.trigger('subscriptionpro:upload:selected', [attachment]);
    };

    window.SubscriptionProComponents.handleRemoveClick = function(e) {
        e.preventDefault();
        
        const $button = $(e.currentTarget);
        if (!$button || !$button.length) return;
        
        const $uploader = $button.closest('.subscriptionpro-uploader');
        const $input = $uploader.find('input[type="hidden"]');
        const $preview = $uploader.find('.subscriptionpro-upload-preview');
        
        $input.val('').trigger('change');
        $preview.empty();
        $button.hide();
        
        $uploader.trigger('subscriptionpro:upload:removed');
    };

    // ==================== Repeater Component ====================
    window.SubscriptionProComponents.initializeRepeaters = function(instance) {
        $('.subscriptionpro-repeater').each((index, element) => {
            window.SubscriptionProComponents.updateRepeaterState($(element));
        });
    };

    window.SubscriptionProComponents.handleRepeaterAdd = function(e, instance) {
        e.preventDefault();
        
        const $button = $(e.currentTarget);
        if (!$button || !$button.length || !instance) return;
        
        const $repeater = $button.closest('.subscriptionpro-repeater');
        const $template = $repeater.find('.subscriptionpro-repeater-template');
        const $rows = $repeater.find('.subscriptionpro-repeater-rows');
        
        if (!$template.length) {
            console.error('Repeater template not found');
            return;
        }
        
        const newRow = $template.html();
        const $newRow = $(newRow);
        
        $rows.append($newRow);
        window.SubscriptionProComponents.updateRepeaterState($repeater);
        
        window.SubscriptionProComponents.initializeRowComponents(instance, $newRow);
        
        $repeater.trigger('subscriptionpro:repeater:row:added', [$newRow]);
    };

    window.SubscriptionProComponents.handleRepeaterRemove = function(e) {
        e.preventDefault();
        
        const $button = $(e.currentTarget);
        if (!$button || !$button.length) return;
        
        const $row = $button.closest('.subscriptionpro-repeater-row');
        const $repeater = $button.closest('.subscriptionpro-repeater');
        
        $row.remove();
        window.SubscriptionProComponents.updateRepeaterState($repeater);
        
        $repeater.trigger('subscriptionpro:repeater:row:removed');
    };

    window.SubscriptionProComponents.updateRepeaterState = function($repeater) {
        if (!$repeater || !$repeater.length) return;
        
        const $rows = $repeater.find('.subscriptionpro-repeater-row');
        const minRows = parseInt($repeater.data('min-rows') || 0);
        const maxRows = parseInt($repeater.data('max-rows') || 999);
        
        $rows.find('.subscriptionpro-repeater-remove').toggle($rows.length > minRows);
        $repeater.find('.subscriptionpro-repeater-add').toggle($rows.length < maxRows);
        
        $rows.each((index, row) => {
            const $row = $(row);
            const newIndex = index;
            
            $row.find('[name]').each((fieldIndex, field) => {
                const $field = $(field);
                const name = $field.attr('name');
                if (!name) return;
                
                const newName = name.replace(/\[\d+\]/, `[${newIndex}]`);
                $field.attr('name', newName);
                
                const id = $field.attr('id');
                if (id) {
                    const newId = id.replace(/_\d+$/, `_${newIndex}`);
                    $field.attr('id', newId);
                    
                    const $label = $(`label[for="${id}"]`);
                    if ($label.length) {
                        $label.attr('for', newId);
                    }
                }
            });
        });
    };

    window.SubscriptionProComponents.initializeRowComponents = function(instance, $row) {
        if (!$row || !$row.length) return;
        
        if (window.SubscriptionProComponents.initializeColorPickers) {
            window.SubscriptionProComponents.initializeColorPickers();
        }
        
        if (window.SubscriptionProComponents.initializeSliders) {
            window.SubscriptionProComponents.initializeSliders();
        }
        
        if (window.SubscriptionProComponents.initializeAccordions) {
            window.SubscriptionProComponents.initializeAccordions();
        }
    };

    // ==================== Chart Component ====================
    window.SubscriptionProComponents.initializeCharts = function(instance, container = document) {
        if (!window.Chart) {
            console.warn('Chart.js library not loaded');
            return;
        }
        
        const $container = $(container);
        $container.find('.subscriptionpro-chart-container canvas').each((index, element) => {
            const $canvas = $(element);
            const chartId = $canvas.attr('id');
            const configData = $canvas.data('config');
            
            if (!configData) {
                console.warn(`Chart configuration missing for: ${chartId}`);
                return;
            }
            
            try {
                const existingChart = Chart.getChart(element);
                if (existingChart) {
                    existingChart.destroy();
                }
                
                // Check if instance and its method exist
                let config = configData;
                if (instance && typeof instance.validateAndParseJSON === 'function') {
                    config = instance.validateAndParseJSON(configData);
                } else {
                    // Fallback parsing
                    try {
                        config = JSON.parse(configData);
                    } catch (e) {
                        config = null;
                    }
                }
                
                if (!config) {
                    console.error('Invalid chart configuration for:', chartId);
                    return;
                }
                
                new Chart(element, config);
                if (instance && instance.components) {
                    instance.components.set(`chart_${chartId}`, element);
                }
            } catch (error) {
                console.error('Chart initialization error for', chartId, ':', error);
            }
        });
    };

    window.SubscriptionProComponents.initializeLazyLoadComponents = function(instance) {
        if (window.SubscriptionProComponents.initializeHeavyCharts) {
            window.SubscriptionProComponents.initializeHeavyCharts(instance);
        }
    };

    window.SubscriptionProComponents.initializeHeavyCharts = function(instance) {
        $('.subscriptionpro-chart-lazy').each((index, element) => {
            const $chart = $(element);
            if (window.SubscriptionProComponents.isInViewport($chart[0])) {
                window.SubscriptionProComponents.initializeCharts(instance, $chart);
            }
        });
    };

    window.SubscriptionProComponents.isInViewport = function(element) {
        if (!element) return false;
        
        const rect = element.getBoundingClientRect();
        return (
            rect.top >= 0 &&
            rect.left >= 0 &&
            rect.bottom <= (window.innerHeight || document.documentElement.clientHeight) &&
            rect.right <= (window.innerWidth || document.documentElement.clientWidth)
        );
    };

    // ==================== Data Table Component ====================
    window.SubscriptionProComponents.initializeDataTables = function(instance, container = document) {
        const $container = $(container);
        $container.find('.subscriptionpro-data-table').each((index, element) => {
            const $table = $(element);
            const tableId = $table.attr('id');

            // Sortable column headers
            $table.find('.subscriptionpro-sortable').on('click', (e) => {
                window.SubscriptionProComponents.handleTableSort(e, $table);
            });

            // Live search: filter rows as user types in the adjacent search input
            const $wrapper = $table.closest('.subscriptionpro-table-wrapper');
            const $searchInput = $wrapper.find('.subscriptionpro-search-input');
            if ($searchInput.length) {
                window.SubscriptionProComponents.bindLiveSearch($searchInput, $table);
            }

            if (instance && instance.components) {
                instance.components.set(`table_${tableId}`, element);
            }
        });
    };

    // Live search: filters visible rows on keyup — no form submit needed for client-side data
    window.SubscriptionProComponents.bindLiveSearch = function($input, $table) {
        let debounceTimer = null;
        $input.on('input keyup', function() {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(function() {
                const query = $input.val().trim().toLowerCase();
                const $rows = $table.find('tbody tr');
                let visibleCount = 0;

                $rows.each(function() {
                    const rowText = $(this).text().toLowerCase();
                    const isMatch = !query || rowText.includes(query);
                    $(this).toggle(isMatch);
                    if (isMatch) visibleCount++;
                });

                // Show/hide empty-state row
                const $empty = $table.find('.subscriptionpro-table-empty').closest('tr');
                if ($empty.length) {
                    $empty.toggle(visibleCount === 0 && query.length > 0);
                }
            }, 200);
        });

        // Clear button also clears the live filter
        const $wrapper = $input.closest('.subscriptionpro-table-wrapper, .subscriptionpro-table-search').parent();
        $wrapper.on('click', '.subscriptionpro-search-clear', function(e) {
            // If we have client-side data (rows in tbody), prevent navigation and just clear
            if ($table.find('tbody tr:not(.subscriptionpro-empty-row)').length > 0) {
                e.preventDefault();
                $input.val('').trigger('input');
            }
        });
    };

    window.SubscriptionProComponents.handleTableSort = function(e, $table) {
        const $header = $(e.currentTarget);
        if (!$header || !$header.length) return;
        
        const columnIndex = $header.index();
        const isAscending = !$header.hasClass('subscriptionpro-sort-asc');
        
        $table.find('.subscriptionpro-sortable').removeClass('subscriptionpro-sort-asc subscriptionpro-sort-desc');
        $header.addClass(isAscending ? 'subscriptionpro-sort-asc' : 'subscriptionpro-sort-desc');
        
        const $rows = $table.find('tbody tr').get();
        
        $rows.sort((a, b) => {
            const aValue = $(a).find('td').eq(columnIndex).text().trim();
            const bValue = $(b).find('td').eq(columnIndex).text().trim();
            
            let comparison = 0;
            if (aValue > bValue) {
                comparison = 1;
            } else if (aValue < bValue) {
                comparison = -1;
            }
            
            return isAscending ? comparison : -comparison;
        });
        
        const $tbody = $table.find('tbody');
        $.each($rows, (index, row) => {
            $tbody.append(row);
        });
    };

    // ==================== Progress Bar Component ====================
    window.SubscriptionProComponents.initializeProgressBars = function(container = document) {
        const $container = $(container);
        $container.find('.subscriptionpro-progress-bar').each((index, element) => {
            const $bar = $(element);
            const percentage = parseFloat($bar.data('percentage')) || 
                              parseFloat($bar.css('width')) || 
                              parseFloat($bar.attr('style')?.match(/width:\s*([\d.]+)%/)?.[1]) || 0;

            $bar.css('width', `${percentage}%`);
            
            const $value = $bar.closest('.subscriptionpro-progress-container').find('.subscriptionpro-progress-value');
            if ($value.length && !$value.text().trim()) {
                $value.text(`${percentage}%`);
            }
        });
    };

    // ==================== Code Editor Component ====================
    window.SubscriptionProComponents.initializeCodeEditors = function() {
        if (typeof wp === 'undefined' || !wp.codeEditor || !$.fn || !$.fn.codeEditor) {
            return;
        }
        
        $('.subscriptionpro-code-editor').each((index, element) => {
            const $editor = $(element);
            if (!$editor.data('code-editor-initialized')) {
                try {
                    const language = $editor.data('language') || 'html';
                    const theme = $editor.data('theme') || 'default';
                    
                    const editorInstance = wp.codeEditor.initialize(element, {
                        codemirror: {
                            mode: language,
                            theme: theme,
                            lineNumbers: true,
                            indentUnit: 2,
                            tabSize: 2,
                            indentWithTabs: false
                        }
                    });
                    if (editorInstance) {
                        $editor.data('code-editor-instance', editorInstance);
                    }
                    $editor.data('code-editor-initialized', true);
                } catch (error) {
                    console.warn('Code editor initialization error:', error);
                }
            }
        });
    };

    $(document).on('subscriptionpro:field:updated', '.subscriptionpro-code-editor', function(event, fieldName, value) {
        const $editor = $(this);
        const editorInstance = $editor.data('code-editor-instance');
        const nextValue = value !== null && value !== undefined ? String(value) : '';

        if (editorInstance && editorInstance.codemirror && typeof editorInstance.codemirror.setValue === 'function') {
            if (editorInstance.codemirror.getValue() !== nextValue) {
                editorInstance.codemirror.setValue(nextValue);
            }
        }

        if ($editor.val() !== nextValue) {
            $editor.val(nextValue);
        }
    });

    // ==================== Widget Component ====================
    window.SubscriptionProComponents.initializeWidgets = function(instance) {
        if (!instance) return;
        
        $('.subscriptionpro-widget').each((index, element) => {
            const $widget = $(element);
            const refreshInterval = $widget.data('refresh-interval');
            
            if (refreshInterval && refreshInterval > 0) {
                window.SubscriptionProComponents.setupWidgetAutoRefresh(instance, $widget, refreshInterval);
            }
        });
    };

    window.SubscriptionProComponents.setupWidgetAutoRefresh = function(instance, $widget, interval) {
        if (!instance || !$widget || !$widget.length) return;
        
        setInterval(() => {
            if (instance.refreshWidget && typeof instance.refreshWidget === 'function') {
                instance.refreshWidget($widget);
            }
        }, interval * 1000);
    };

    window.SubscriptionProComponents.handleWidgetRefresh = function(e, instance) {
        e.preventDefault();
        
        const $button = $(e.currentTarget);
        if (!$button || !$button.length || !instance) return;
        
        const $widget = $button.closest('.subscriptionpro-widget');
        
        if (instance.refreshWidget && typeof instance.refreshWidget === 'function') {
            instance.refreshWidget($widget);
        }
    };

    // ==================== Toast/Message Component ====================
    window.SubscriptionProComponents.showMessage = function(instance, message, type = 'info', duration = 5000) {
        if (!message) return;
        
        const messageId = 'ug-message-' + Date.now();
        const messageHtml = `
            <div id="${messageId}" class="subscriptionpro-toast-message subscriptionpro-toast-${type}">
                <div class="subscriptionpro-toast-icon-wrapper">
                    <span class="subscriptionpro-toast-icon dashicons ${window.SubscriptionProComponents.getToastIcon(type)}"></span>
                </div>
                <div class="subscriptionpro-toast-content">
                    <div class="subscriptionpro-toast-title">${window.SubscriptionProComponents.getToastTitle(type)}</div>
                    <div class="subscriptionpro-toast-text">${instance.escapeHtml ? instance.escapeHtml(message) : message}</div>
                </div>
                <button type="button" class="subscriptionpro-toast-close" aria-label="Dismiss">
                    <span class="dashicons dashicons-no"></span>
                </button>
            </div>
        `;

        let $toastContainer = $('.subscriptionpro-toast-container');
        if (!$toastContainer.length) {
            $toastContainer = $('<div class="subscriptionpro-toast-container"></div>');
            $('body').append($toastContainer);
        }

        $toastContainer.append(messageHtml);
        const $toast = $(`#${messageId}`);

        setTimeout(() => {
            $toast.addClass('subscriptionpro-toast-show');
        }, 10);

        if (duration > 0) {
            setTimeout(() => {
                window.SubscriptionProComponents.dismissToast($toast);
            }, duration);
        }

        $toast.find('.subscriptionpro-toast-close').on('click', () => {
            window.SubscriptionProComponents.dismissToast($toast);
        });

        return messageId;
    };

    window.SubscriptionProComponents.dismissToast = function($toast) {
        if (!$toast || !$toast.length) return;
        
        $toast.removeClass('subscriptionpro-toast-show');
        setTimeout(() => {
            $toast.remove();
        }, 300);
    };

    window.SubscriptionProComponents.getToastIcon = function(type) {
        const icons = {
            'success': 'dashicons-yes-alt',
            'error': 'dashicons-dismiss',
            'warning': 'dashicons-warning',
            'info': 'dashicons-info'
        };
        return icons[type] || icons.info;
    };

    window.SubscriptionProComponents.getToastTitle = function(type) {
        const titles = {
            'success': 'Success',
            'error': 'Error',
            'warning': 'Warning',
            'info': 'Information'
        };
        return titles[type] || titles.info;
    };

    window.SubscriptionProComponents.handleDismissClick = function(e) {
        e.preventDefault();
        
        const $button = $(e.currentTarget);
        if (!$button || !$button.length) return;
        
        const $message = $button.closest('.subscriptionpro-message, .subscriptionpro-alert');
        
        $message.fadeOut(300, function() {
            $(this).remove();
        });
    };

    // ==================== Bulk Actions ====================
    window.SubscriptionProComponents.handleBulkActionApply = function(e, instance) {
        e.preventDefault();
        
        const $button = $(e.currentTarget);
        if (!$button || !$button.length || !instance) return;
        
        const $container = $button.closest('.subscriptionpro-bulk-actions');
        const $select = $container.find('.subscriptionpro-bulk-action-select');
        const action = $select.val();
        const bulkKey = `bulk_${action}`;

        if (!action) {
            if (instance.showMessage) {
                instance.showMessage('Please select a bulk action', 'warning');
            }
            return;
        }
        
        const selectedItems = window.SubscriptionProComponents.getSelectedItems();
        if (selectedItems.length === 0) {
            if (instance.showMessage) {
                instance.showMessage('Please select items to perform bulk action', 'warning');
            }
            return;
        }
        
        if (!confirm('Are you sure you want to perform this bulk action?')) {
            return;
        }

        if (instance.isInQueue && instance.isInQueue(bulkKey)) {
            return;
        }

        if (instance.addToQueue) instance.addToQueue(bulkKey);
        if (instance.showLoading) instance.showLoading($button);
        
        const elementNonce = $container.data('nonce') || $button.data('nonce');
        const nonce = elementNonce || instance.ajaxParams.nonce;
        
        if (!instance.ajaxManager) {
            console.error('AJAX Manager not available');
            if (instance.showMessage) {
                instance.showMessage('AJAX Manager not available', 'error');
            }
            if (instance.hideLoading) instance.hideLoading($button);
            if (instance.removeFromQueue) instance.removeFromQueue(bulkKey);
            return;
        }
        
        instance.ajaxManager.post(instance.ajaxParams.ajaxurl, {
            action: 'subscriptionpro_bulk_action',
            bulk_action: action,
            items: selectedItems,
            nonce: nonce
        })
        .then(response => {
            if (instance.responseHandler && instance.responseHandler.handle) {
                instance.responseHandler.handle(response, {
                    sourceElement: $button,
                    sourceType: 'bulk-action'
                });
            }
        })
        .catch(error => {
            console.error('Bulk action failed:', error);
            if (instance.showMessage) {
                instance.showMessage(error.message || 'Bulk action failed', 'error');
            }
        })
        .finally(() => {
            if (instance.hideLoading) instance.hideLoading($button);
            if (instance.removeFromQueue) instance.removeFromQueue(bulkKey);
        });
    };

    window.SubscriptionProComponents.getSelectedItems = function() {
        const selectedItems = [];
        $('.subscriptionpro-row-selector:checked').each((index, element) => {
            selectedItems.push($(element).val());
        });
        return selectedItems;
    };

    // ==================== Dynamic Content Loading ====================
    window.SubscriptionProComponents.handleDynamicLoad = function(e, instance) {
        e.preventDefault();
        
        const $trigger = $(e.currentTarget);
        if (!$trigger || !$trigger.length || !instance) return;
        
        const target = $trigger.data('dynamic-load');
        const source = $trigger.data('source');
        const loadKey = `load_${source}`;
        
        const $target = $(target);
        if (!$target.length) {
            console.error('Dynamic load target not found:', target);
            return;
        }

        if (instance.isInQueue && instance.isInQueue(loadKey)) {
            return;
        }

        if (instance.addToQueue) instance.addToQueue(loadKey);
        if (instance.showLoading) instance.showLoading($target);
        
        const elementNonce = $trigger.data('nonce');
        const nonce = elementNonce || instance.ajaxParams.nonce;
        
        if (!instance.ajaxManager) {
            console.error('AJAX Manager not available');
            if (instance.showMessage) {
                instance.showMessage('AJAX Manager not available', 'error');
            }
            if (instance.hideLoading) instance.hideLoading($target);
            if (instance.removeFromQueue) instance.removeFromQueue(loadKey);
            return;
        }
        
        instance.ajaxManager.get(instance.ajaxParams.ajaxurl, {
            action: 'subscriptionpro_load_data',
            source: source,
            context: $trigger.data('context') || {},
            nonce: nonce
        })
        .then(response => {
            if (instance.responseHandler && instance.responseHandler.handle) {
                instance.responseHandler.handle(response, {
                    sourceElement: $target,
                    sourceType: 'dynamic-load'
                });
            }
        })
        .catch(error => {
            console.error('Dynamic content load failed:', error);
            if (instance.showMessage) {
                instance.showMessage('Failed to load dynamic content: ' + error.message, 'error');
            }
        })
        .finally(() => {
            if (instance.hideLoading) instance.hideLoading($target);
            if (instance.removeFromQueue) instance.removeFromQueue(loadKey);
        });
    };

    // ==================== Real-time Updates ====================
    window.SubscriptionProComponents.handleRealtimeUpdate = function(e, data, instance) {
        if (!data) return;
        
        if (data.component && data.html) {
            const $component = $(data.component);
            if ($component.length) {
                $component.html(data.html);
                if (window.SubscriptionProComponents.initializeCharts) {
                    window.SubscriptionProComponents.initializeCharts(instance, $component);
                }
                if (window.SubscriptionProComponents.initializeAccordions) {
                    window.SubscriptionProComponents.initializeAccordions();
                }
            }
        }
        
        if (data.stats) {
            window.SubscriptionProComponents.updateStats(data.stats);
        }
    };

    window.SubscriptionProComponents.updateStats = function(stats) {
        if (!stats) return;
        
        Object.keys(stats).forEach(statId => {
            const $stat = $(`#${statId}`);
            if ($stat.length) {
                const newValue = stats[statId];
                const oldValue = $stat.data('current-value');
                
                $stat.text(newValue);
                $stat.data('current-value', newValue);
                
                if (oldValue !== undefined && oldValue !== newValue) {
                    $stat.addClass('subscriptionpro-stat-updated');
                    setTimeout(() => {
                        $stat.removeClass('subscriptionpro-stat-updated');
                    }, 1000);
                }
            }
        });
    };

    // Log successful initialization

})(jQuery);
