import { createApp } from 'vue';
import ElementPlus from 'element-plus';
import es from 'element-plus/es/locale/lang/es';

import 'element-plus/dist/index.css';
import 'element-plus/theme-chalk/dark/css-vars.css';

import ModulePlaceholder from './ModulePlaceholder.vue';
import AttendanceClock from './attendance/AttendanceClock.vue';
import AbsenceTrend from './dashboard/AbsenceTrend.vue';
import ElementField from './fields/ElementField.vue';
import HolidaysModule from './holidays/HolidaysModule.vue';
import PeriodDetail from './incidents/PeriodDetail.vue';
import PeriodsModule from './incidents/PeriodsModule.vue';
import KioskClock from './kiosk/KioskClock.vue';
import RolesModule from './roles/RolesModule.vue';
import SchedulesModule from './schedules/SchedulesModule.vue';
import UsersModule from './users/UsersModule.vue';

const components = {
    'absence-trend': AbsenceTrend,
    'module-placeholder': ModulePlaceholder,
    'attendance-clock': AttendanceClock,
    'el-field': ElementField,
    'holidays-module': HolidaysModule,
    'kiosk-clock': KioskClock,
    'period-detail': PeriodDetail,
    'periods-module': PeriodsModule,
    'roles-module': RolesModule,
    'schedules-module': SchedulesModule,
    'users-module': UsersModule,
};

/**
 * Mount every Vue island found in the current Blade page.
 */
export function mountIslands(islands) {
    islands.forEach((element) => {
        const component = components[element.dataset.vueComponent];

        if (!component) {
            console.warn(`[Vue] Componente no registrado: ${element.dataset.vueComponent}`);

            return;
        }

        let props = {};

        if (element.dataset.props) {
            try {
                props = JSON.parse(element.dataset.props);
            } catch (error) {
                console.error('[Vue] No se pudieron leer los props del componente.', error);
            }
        }

        createApp(component, props).use(ElementPlus, { locale: es }).mount(element);
    });
}
