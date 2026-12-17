import './bootstrap';

import Alpine from 'alpinejs';
import compose, { deliveryPreview } from './compose';
import { journalNote } from './journal';

window.Alpine = Alpine;

Alpine.data('compose', compose);
Alpine.data('deliveryPreview', deliveryPreview);

Alpine.data('journalNote', journalNote);
Alpine.start();
