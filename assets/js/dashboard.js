document.addEventListener('DOMContentLoaded', function() {
    if (typeof Chart !== 'undefined') {
        initializeCharts();
    }
});

function initializeCharts() {
    // expenseChart uniquement (trendChart est initialisé directement dans dashboard.php avec les données PHP)
    const expenseChart = document.getElementById('expenseChart');
    if (expenseChart) createExpenseChart(expenseChart);
}

function createExpenseChart(canvas) {
    new Chart(canvas.getContext('2d'), {
        type: 'doughnut',
        data: {
            labels: [],
            datasets: [{ data: [], backgroundColor: ['#f59e0b','#10b981','#3b82f6','#8b5cf6'] }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'bottom' } }
        }
    });
}
