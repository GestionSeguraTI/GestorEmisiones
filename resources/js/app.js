// resources/js/app.js
import './bootstrap';
import '../css/app.css';

import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import Toast, { POSITION } from 'vue-toastification';
import 'vue-toastification/dist/index.css';

import { createPinia } from 'pinia';

// Ziggy
import { ZiggyVue } from 'ziggy-js';
import { route } from 'ziggy-js';

// FontAwesome
import { library } from '@fortawesome/fontawesome-svg-core';
import { faClock as faClockRegular } from '@fortawesome/free-regular-svg-icons';
import {
  faUserSecret,
  faClock,
  faFileExcel,
  faPenToSquare,
  faNoteSticky,
  faClipboardList,
  faCar,
  faHeartPulse,
  faHandHoldingHeart,
  faFileInvoice,
  faTriangleExclamation,
  faListUl,
  faPlus,
  faPaperclip,
  faCommentDots,
  faFolderPlus,
  faImage,
  faFilePdf,
  faFileAudio,
  faFileVideo,
  faFileZipper,
  faSliders,
  faSort,
  faSortUp,
  faSortDown,
  faCalendarDay,
  

  faListCheck,
  faMoneyBillTransfer,
  faCalendarCheck,
  faMagnifyingGlass,
  faRotateLeft,
  faSpinner,
  faFolderOpen,
  faClockRotateLeft,
  faRightToBracket ,
  faFlagCheckered,
  faChartPie,
  faChartLine,
  faFileWord,
  faFilePowerpoint,
  faArrowRight,
  faFileLines,
  faFile,
  faUser,
  faXmark,
  faPen,
  faLock,
  faRightLeft,
  faCircleExclamation,
  faCircleCheck,
  faChevronLeft,
  faChevronRight,
   faChartBar, 
   faMoneyCheckDollar,
  faTable,
  faFilter,
  faDownload,
  faCalendarAlt,
  faDatabase,
  faLightbulb,
  faSearch,
  faBell,
  faEnvelope,
  faRotateRight,
  faGear,
  faUserCircle,
faClipboardCheck ,
  faEye,
  faTrashCan,
  faEllipsisVertical,

  // Íconos extra que estaban en master (si no los tienes instalados, elimina estos)
  faKitMedical,
  faFileInvoiceDollar,
  faArrowUpFromBracket,
  faCloudArrowUp,
  faUpload,
  faFileMedical,
} from '@fortawesome/free-solid-svg-icons';
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';

// Vue Good Table
import VueGoodTable from 'vue-good-table-next';

const appName = document.getElementsByTagName('title')[0]?.innerText || 'Laravel';

library.add(
  faClockRegular,
  faUserSecret,
  faClock,
  faCar,
  faHeartPulse,
  faHandHoldingHeart,
  faFolderPlus,
  faArrowRight,
  faPaperclip,
  faCommentDots,
  
  faListCheck,
  faImage,
  faFilePdf,
  faRightToBracket ,
  faFileAudio,
  faMoneyBillTransfer,
  faClipboardCheck ,
  faFileVideo,
  faFileZipper,
  faFileWord,
  faFileExcel,
  faSliders,
  faSort,
  faSortUp,
  faSortDown,
  faCalendarDay,
  faCalendarCheck,
  faMagnifyingGlass,
  faRotateLeft,
  faSpinner,
  faFolderOpen,
  faClockRotateLeft,
  faMoneyCheckDollar,
  faFlagCheckered,
  faChartPie,
  faChartLine,
  faFileInvoice,
  faTriangleExclamation,
  faFilePowerpoint,
  faFileLines,
  faFile,
  faPenToSquare,
  faLock,
  faUser,
  faXmark,
  faNoteSticky,
  faClipboardList,
  faListUl,
  faPlus,
  faPen,
  faRightLeft,
  faCircleExclamation,
  faCircleCheck,
  faChevronLeft,
  faChevronRight,
   faChartBar,
  faTable,
  faFilter,
  faDownload,
  faCalendarAlt,
  faDatabase,
  faLightbulb,
  faSearch,
  faBell,
  faEnvelope,
  faRotateRight,
  faGear,
  faUserCircle,
  faEye,
  faTrashCan,
  faEllipsisVertical,

  // Extras de master (si no aplican, puedes borrarlos)
  faKitMedical,
  faFileInvoiceDollar,
  faArrowUpFromBracket,
  faCloudArrowUp,
  faUpload,
  faFileMedical
);

createInertiaApp({
  title: (title) => (!title || title === appName ? appName : `${title} - ${appName}`),
  resolve: (name) =>
    resolvePageComponent(`./Pages/${name}.vue`, import.meta.glob('./Pages/**/*.vue')),
  setup({ el, App, props, plugin }) {
    const app = createApp({ render: () => h(App, props) });

    app
      .use(createPinia())
      .use(plugin)
      .use(Toast, {
        position: POSITION.TOP_RIGHT,
        timeout: 2000,
        closeOnClick: true,
        pauseOnFocusLoss: true,
        pauseOnHover: true,
        draggable: false,
        hideProgressBar: true,
        toastClassName: 'sggs-toast',
      })
      .use(ZiggyVue, { Ziggy: window.Ziggy, route })
      .component('FontAwesomeIcon', FontAwesomeIcon)
      .component('VueGoodTable', VueGoodTable);

    // Para usar route() en templates o <script setup> sin importar cada vez
    app.config.globalProperties.route = route;

    app.mount(el);
    return app;
  },
  progress: { color: '#4B5563' },
});
