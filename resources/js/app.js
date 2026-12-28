import './bootstrap';

import Alpine from 'alpinejs';
import compose from './compose';
import { deliveryPreview } from './compose/delivery-preview';
import { journalNote } from './journal';

window.Alpine = Alpine;

Alpine.data('compose', compose);
Alpine.data('deliveryPreview', deliveryPreview);

Alpine.data('journalNote', journalNote);
Alpine.start();
