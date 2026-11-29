import MatomoWidget from './components/widgets/MatomoWidget.vue';

Statamic.booting(() => {
    Statamic.$components.register('MatomoWidget', MatomoWidget);
});
