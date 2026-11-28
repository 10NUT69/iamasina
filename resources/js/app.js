import './bootstrap';
import './components/pwa';
import './components/combobox';
import './components/listing-filter-panel';
import './components/dealer-stock-filters';
import './components/character-counter';
import './components/toast';
import './components/favorites';
import './components/saved-searches';
import dealerDirectory from './components/dealer-directory';
import listingGallery from './components/listing-gallery';

import Alpine from 'alpinejs';
window.Alpine = Alpine;

Alpine.data('listingGallery', listingGallery);
Alpine.data('dealerDirectory', dealerDirectory);
Alpine.start();
