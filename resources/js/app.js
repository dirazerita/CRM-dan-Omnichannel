import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';
import './core.js';
import { inbox, simulator } from './inbox.js';
import { flowBuilder } from './flow.js';
import { kanban, itemsEditor, actionsEditor, rulesEditor, stepsEditor, fieldsEditor, store, booking, signature, campaign, kunjungan, impor } from './parts.js';
import { rangka, grafik } from './core.js';

Alpine.plugin(collapse);
Object.entries({ rangka, grafik, inbox, simulator, flowBuilder, kanban, itemsEditor, actionsEditor, rulesEditor, stepsEditor, fieldsEditor, store, booking, signature, campaign, kunjungan, impor }).forEach(([k, v]) => Alpine.data(k, v));
window.Alpine = Alpine;
Alpine.start();
