/**
 * Font Awesome Free icons, wrapped as Vue components.
 *
 * Only the icons imported here are bundled. The export names match the
 * icon names the starter kit's components used, so those components keep
 * their markup while the whole site draws from one icon set.
 */
import type { IconDefinition } from '@fortawesome/fontawesome-svg-core';
import {
    faArrowRightFromBracket,
    faArrowsRotate,
    faBars,
    faBell,
    faBookOpen,
    faCheck,
    faChevronDown,
    faChevronRight,
    faChevronUp,
    faCircle,
    faCircleCheck,
    faCircleExclamation,
    faCircleHalfStroke,
    faCircleInfo,
    faCircleNotch,
    faCircleXmark,
    faCodeBranch,
    faCopy,
    faDesktop,
    faEllipsis,
    faEye,
    faEyeSlash,
    faFolder,
    faGear,
    faKey,
    faLock,
    faMagnifyingGlass,
    faMinus,
    faMoon,
    faQrcode,
    faShieldHalved,
    faSliders,
    faSort,
    faSun,
    faTableCells,
    faTrashCan,
    faTriangleExclamation,
    faUser,
    faUserCheck,
    faXmark,
} from '@fortawesome/free-solid-svg-icons';
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';
import type { FunctionalComponent } from 'vue';
import { h } from 'vue';

export type IconComponent = FunctionalComponent;

function icon(definition: IconDefinition, spin = false): IconComponent {
    const component: FunctionalComponent = (_props, { attrs }) =>
        h(FontAwesomeIcon, {
            icon: definition,
            spin,
            // Decorative by default; give the button or link a label instead.
            'aria-hidden': 'true',
            ...attrs,
        });
    component.displayName = `Icon(${definition.iconName})`;

    return component;
}

export const AlertCircle = icon(faCircleExclamation);
export const Bell = icon(faBell);
export const BookOpen = icon(faBookOpen);
export const Check = icon(faCheck);
export const ChevronDown = icon(faChevronDown);
export const ChevronRight = icon(faChevronRight);
export const ChevronUp = icon(faChevronUp);
export const ChevronsUpDown = icon(faSort);
export const Circle = icon(faCircle);
export const CircleCheckIcon = icon(faCircleCheck);
export const Copy = icon(faCopy);
export const Eye = icon(faEye);
export const EyeOff = icon(faEyeSlash);
export const Folder = icon(faFolder);
export const FolderGit2 = icon(faCodeBranch);
export const HalfStroke = icon(faCircleHalfStroke);
export const InfoIcon = icon(faCircleInfo);
export const KeyRound = icon(faKey);
export const LayoutGrid = icon(faTableCells);
export const Loader2Icon = icon(faCircleNotch, true);
export const LockKeyhole = icon(faLock);
export const LogOut = icon(faArrowRightFromBracket);
export const Menu = icon(faBars);
export const MinusIcon = icon(faMinus);
export const Monitor = icon(faDesktop);
export const Moon = icon(faMoon);
export const MoreHorizontal = icon(faEllipsis);
export const OctagonXIcon = icon(faCircleXmark);
export const PanelLeftClose = icon(faBars);
export const PanelLeftOpen = icon(faBars);
export const RefreshCw = icon(faArrowsRotate);
export const ScanLine = icon(faQrcode);
export const Search = icon(faMagnifyingGlass);
export const Settings = icon(faGear);
export const ShieldCheck = icon(faShieldHalved);
export const SlidersIcon = icon(faSliders);
export const Sun = icon(faSun);
export const Trash2 = icon(faTrashCan);
export const TriangleAlertIcon = icon(faTriangleExclamation);
export const UserCheck = icon(faUserCheck);
export const UserIcon = icon(faUser);
export const X = icon(faXmark);
export const XIcon = icon(faXmark);
