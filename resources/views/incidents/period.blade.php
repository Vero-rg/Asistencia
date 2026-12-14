<x-layouts.app :title="__('Periodo de nómina')">
    <div class="mx-auto w-full max-w-7xl space-y-4">
        <div
            data-vue-component="period-detail"
            data-props="{{ json_encode($vueProps, JSON_UNESCAPED_UNICODE) }}"
        ></div>
    </div>
</x-layouts.app>
