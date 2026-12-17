import './bootstrap';

import Alpine from 'alpinejs';
import compose from './compose';
import { journalNote, journalReader } from './journal';

window.Alpine = Alpine;

Alpine.data('compose', compose);

Alpine.data('journalNote', journalNote);
Alpine.data('journalReader', journalReader);
Alpine.start();
