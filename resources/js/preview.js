// The editor's live preview frame: Alpine, bundled with the app instead of loaded from a CDN.
import Alpine from 'alpinejs';
import { downloadVCard } from './vcard.mjs';
import { isDeadButton } from './block-address';
import { tr } from './words';

window.Alpine = Alpine;
window.downloadVCard = downloadVCard;
window.isDeadButton = isDeadButton;
Alpine.magic('tr', () => tr);
Alpine.start();
