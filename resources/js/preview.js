// The editor's live preview frame: Alpine, bundled with the app instead of loaded from a CDN.
import Alpine from 'alpinejs';
import { downloadVCard } from './vcard.mjs';
import { isDeadButton, isEmptyBlock } from './block-address';
import { tr } from './words';

window.Alpine = Alpine;
window.downloadVCard = downloadVCard;
window.isDeadButton = isDeadButton;
window.isEmptyBlock = isEmptyBlock;
Alpine.magic('tr', () => tr);
Alpine.start();
