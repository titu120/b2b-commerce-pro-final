/**
 * B2B Commerce Reporting JavaScript
 * Handles analytics charts and reporting functionality
 */

(function($) {
    'use strict';

    // Initialize when document is ready
    $(document).ready(function() {
        initReportingCharts();
        initSalesAnalytics();
    });

    /**
     * Initialize reporting charts
     */
    function initReportingCharts() {
        // Check if Chart.js is available
        if (typeof Chart === 'undefined') {
            console.warn('Chart.js is not loaded. Charts will not be displayed.');
            return;
        }

        // Revenue chart
        const revenueCtx = document.getElementById("revenue-chart");
        if (revenueCtx) {
            new Chart(revenueCtx.getContext("2d"), {
                type: "line",
                data: {
                    labels: [
                        b2bReporting.i18n.jan || "Jan",
                        b2bReporting.i18n.feb || "Feb", 
                        b2bReporting.i18n.mar || "Mar",
                        b2bReporting.i18n.apr || "Apr",
                        b2bReporting.i18n.may || "May",
                        b2bReporting.i18n.jun || "Jun"
                    ],
                    datasets: [{
                        label: b2bReporting.i18n.revenue || "Revenue",
                        data: [12000, 19000, 15000, 25000, 22000, 30000],
                        borderColor: "rgb(75, 192, 192)",
                        tension: 0.1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            beginAtZero: true
                        }
                    }
                }
            });
        }
        
        // Orders chart
        const ordersCtx = document.getElementById("orders-chart");
        if (ordersCtx) {
            new Chart(ordersCtx.getContext("2d"), {
                type: "bar",
                data: {
                    labels: [
                        b2bReporting.i18n.jan || "Jan",
                        b2bReporting.i18n.feb || "Feb",
                        b2bReporting.i18n.mar || "Mar", 
                        b2bReporting.i18n.apr || "Apr",
                        b2bReporting.i18n.may || "May",
                        b2bReporting.i18n.jun || "Jun"
                    ],
                    datasets: [{
                        label: b2bReporting.i18n.orders || "Orders",
                        data: [65, 59, 80, 81, 56, 55],
                        backgroundColor: "rgba(54, 162, 235, 0.2)",
                        borderColor: "rgb(54, 162, 235)",
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            beginAtZero: true
                        }
                    }
                }
            });
        }
    }

    /**
     * Initialize sales analytics functionality
     */
    function initSalesAnalytics() {
        // Date range selector functionality
        $('#date-range').on('change', function() {
            updateSalesData();
        });
    }

    /**
     * Update sales data based on selected date range
     */
    function updateSalesData() {
        const dateRange = $('#date-range').val();
        
        if (!dateRange) {
            console.warn('No date range selected');
            return;
        }

        // Show loading state
        $('.sales-metrics').addClass('loading');

        // Make AJAX request to get updated data
        $.ajax({
            url: b2bReporting.ajaxUrl,
            type: 'POST',
            data: {
                action: 'b2b_get_sales_analytics',
                nonce: b2bReporting.nonce,
                date_range: dateRange
            },
            success: function(response) {
                if (response.success) {
                    updateSalesCharts(response.data);
                } else {
                    console.error('Failed to load sales data:', response.data);
                }
            },
            error: function(xhr, status, error) {
                console.error('AJAX error:', error);
            },
            complete: function() {
                $('.sales-metrics').removeClass('loading');
            }
        });
    }

    /**
     * Update sales charts with new data
     */
    function updateSalesCharts(data) {
        // Update revenue by type chart
        if (data.revenue_by_type && $('#revenue-by-type').length) {
            // Implementation for revenue by type chart
            console.log('Updating revenue by type chart:', data.revenue_by_type);
        }

        // Update top products chart
        if (data.top_products && $('#top-products').length) {
            // Implementation for top products chart
            console.log('Updating top products chart:', data.top_products);
        }

        // Update sales trend chart
        if (data.sales_trend && $('#sales-trend').length) {
            // Implementation for sales trend chart
            console.log('Updating sales trend chart:', data.sales_trend);
        }
    }

    /**
     * Global function for updating sales data (called from PHP)
     */
    window.updateSalesData = updateSalesData;

})(jQuery);
