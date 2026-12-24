import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';
import './core.js';
import { inbox, simulator } from './inbox.js';
import { flowBuilder } from './flow.js';
import { widget } from './widget.js';
import { kanban, itemsEditor, actionsEditor, rulesEditor, stepsEditor, fieldsEditor, store, booking, signature, campaign, kunjungan, impor, kartuNama, pageEditor, hitungMundur, sambungHp, menuSitus, chatBlibli } from './parts.js';
import { rangka, grafik, menu } from './core.js';
import { telepon, papanTelepon, aturTelepon, hpLatihan } from './phone.js';

Alpine.plugin(collapse);
Object.entries({ telepon, papanTelepon, aturTelepon, hpLatihan, rangka, grafik, menu, inbox, simulator, flowBuilder, widget, kanban, itemsEditor, actionsEditor, rulesEditor, stepsEditor, fieldsEditor, store, booking, signature, campaign, kunjungan, impor, kartuNama, pageEditor, hitungMundur, sambungHp, menuSitus, chatBlibli }).forEach(([k, v]) => Alpine.data(k, v));
window.Alpine = Alpine;
Alpine.start();
