// The editor's live preview frame: Alpine, bundled with the app instead of loaded from a CDN.
import Alpine from 'alpinejs';
import { downloadVCard } from './vcard.mjs';
import { isDeadButton } from './block-address';

window.Alpine = Alpine;
window.downloadVCard = downloadVCard;
window.isDeadButton = isDeadButton;
Alpine.start();
