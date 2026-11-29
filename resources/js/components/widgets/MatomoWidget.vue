<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Alert, Widget } from '@statamic/cms/ui';
import Chart from 'chart.js/auto';

const props = defineProps({
    title: {
        type: String,
        default: 'Matomo Statistics',
    },
    dashboardUrl: {
        type: String,
        default: null,
    },
    configured: {
        type: Boolean,
        default: false,
    },
    error: {
        type: String,
        default: null,
    },
    stats: {
        type: Object,
        default: () => ({}),
    },
    metrics: {
        type: Array,
        default: () => ['nb_visits', 'nb_actions'],
    },
    chartType: {
        type: String,
        default: 'line',
    },
    chartHeight: {
        type: Number,
        default: 300,
    },
});

const METRIC_STYLES = {
    nb_visits: { label: 'Visits', color: '#2563eb' },
    nb_actions: { label: 'Actions', color: '#16a34a' },
    nb_uniq_visitors: { label: 'Unique Visitors', color: '#9333ea' },
    nb_users: { label: 'Users', color: '#ea580c' },
    bounce_count: { label: 'Bounces', color: '#dc2626' },
    sum_visit_length: { label: 'Total Time (s)', color: '#0891b2' },
    max_actions: { label: 'Max Actions', color: '#ca8a04' },
};

const FALLBACK_COLORS = ['#2563eb', '#16a34a', '#9333ea', '#ea580c', '#0891b2', '#db2777'];

const canvasRef = ref(null);
let chartInstance = null;

const labels = computed(() => Object.keys(props.stats || {}));

const hasData = computed(() => labels.value.length > 0);

const normalizedHeight = computed(() => {
    const height = Number(props.chartHeight);
    return Number.isFinite(height) && height >= 120 ? height : 300;
});

function formatMetricLabel(key) {
    if (METRIC_STYLES[key]?.label) {
        return METRIC_STYLES[key].label;
    }

    return key
        .replace(/^nb_/, '')
        .replace(/_/g, ' ')
        .replace(/\b\w/g, (char) => char.toUpperCase());
}

function buildDatasets() {
    const entries = Object.values(props.stats || {});

    return props.metrics.map((metric, index) => {
        const style = METRIC_STYLES[metric];
        const color = style?.color ?? FALLBACK_COLORS[index % FALLBACK_COLORS.length];

        return {
            label: formatMetricLabel(metric),
            data: entries.map((day) => Number(day?.[metric] ?? 0)),
            borderColor: color,
            backgroundColor: props.chartType === 'bar' ? `${color}cc` : color,
            fill: false,
            tension: 0.25,
            spanGaps: false,
        };
    });
}

function renderChart() {
    if (chartInstance) {
        chartInstance.destroy();
        chartInstance = null;
    }

    if (!canvasRef.value || !props.configured || props.error || !hasData.value) {
        return;
    }

    const ctx = canvasRef.value.getContext('2d');
    if (!ctx) {
        return;
    }

    const isDark = document.documentElement.classList.contains('dark');
    const tickColor = isDark ? '#a1a1aa' : '#52525b';
    const gridColor = isDark ? 'rgba(255, 255, 255, 0.08)' : 'rgba(0, 0, 0, 0.06)';
    const step = Math.max(1, Math.ceil(labels.value.length / 8));

    chartInstance = new Chart(ctx, {
        type: props.chartType === 'bar' ? 'bar' : 'line',
        data: {
            labels: labels.value,
            datasets: buildDatasets(),
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: {
                mode: 'index',
                intersect: false,
            },
            plugins: {
                legend: {
                    labels: {
                        color: tickColor,
                    },
                },
            },
            scales: {
                x: {
                    grid: {
                        color: gridColor,
                    },
                    ticks: {
                        color: tickColor,
                        callback(val, index) {
                            return index % step === 0 ? this.getLabelForValue(val) : '';
                        },
                    },
                },
                y: {
                    beginAtZero: true,
                    grid: {
                        color: gridColor,
                    },
                    ticks: {
                        color: tickColor,
                        precision: 0,
                    },
                },
            },
        },
    });
}

onMounted(renderChart);

watch(
    () => [props.stats, props.metrics, props.chartType, props.chartHeight, props.configured, props.error],
    renderChart,
    { deep: true },
);

onBeforeUnmount(() => {
    if (chartInstance) {
        chartInstance.destroy();
        chartInstance = null;
    }
});
</script>

<template>
    <Widget :title="title" icon="chart-increase" :href="dashboardUrl || undefined">
        <div class="p-4">
            <Alert
                v-if="!configured"
                variant="warning"
                heading="Matomo is not configured"
                text="Set MATOMO_URL, MATOMO_SITE_ID, and MATOMO_API_TOKEN in your .env file to display statistics."
                :live="false"
            />
            <Alert
                v-else-if="error"
                variant="error"
                heading="Unable to load Matomo statistics"
                :text="error"
                :live="false"
            />
            <Alert
                v-else-if="!hasData"
                variant="default"
                heading="No statistics available"
                text="Matomo returned no data for the selected date range."
                :live="false"
            />
            <div v-else :style="{ height: `${normalizedHeight}px` }" class="relative w-full">
                <canvas ref="canvasRef" role="img" :aria-label="`${title} chart`" />
            </div>
        </div>
    </Widget>
</template>
