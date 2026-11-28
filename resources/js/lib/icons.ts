/**
 * Font Awesome Free icons, wrapped as Vue components.
 *
 * Only the icons imported here are bundled. The export names match the
 * icon names the starter kit's components used, so those components keep
 * their markup while the whole site draws from one icon set.
 */
import type { IconDefinition } from '@fortawesome/fontawesome-svg-core';
import {
    faAlignCenter,
    faArrowRightFromBracket,
    faArrowsRotate,
    faBars,
    faBell,
    faBold,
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
    faCode,
    faCodeBranch,
    faComment,
    faCopy,
    faDesktop,
    faEllipsis,
    faEnvelope,
    faEnvelopeOpenText,
    faEye,
    faEyeSlash,
    faFlag,
    faFolder,
    faFont,
    faGear,
    faImage,
    faItalic,
    faKey,
    faLink,
    faList,
    faListUl,
    faLock,
    faMagnifyingGlass,
    faMinus,
    faMobileScreen,
    faMoon,
    faPalette,
    faPaperclip,
    faPen,
    faQrcode,
    faQuoteLeft,
    faReply,
    faShieldHalved,
    faSliders,
    faSort,
    faStrikethrough,
    faSun,
    faTableCells,
    faTerminal,
    faTextHeight,
    faThumbtack,
    faTrashCan,
    faTriangleExclamation,
    faUnderline,
    faUpload,
    faUser,
    faUserCheck,
    faUserPen,
    faVideo,
    faXmark,
} from '@fortawesome/free-solid-svg-icons';
import { faBell as faBellRegular } from '@fortawesome/free-regular-svg-icons';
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

// Forums and the editor
export const AlignCenter = icon(faAlignCenter);
export const BellRegular = icon(faBellRegular);
export const Bold = icon(faBold);
export const Code = icon(faCode);
export const Font = icon(faFont);
export const ImageIcon = icon(faImage);
export const Italic = icon(faItalic);
export const LinkIcon = icon(faLink);
export const ListUl = icon(faListUl);
export const ListIcon = icon(faList);
export const Flag = icon(faFlag);
export const ShieldIcon = icon(faShieldHalved);
export const Letter = icon(faEnvelopeOpenText);
export const Envelope = icon(faEnvelope);
export const Palette = icon(faPalette);
export const Paperclip = icon(faPaperclip);
export const Pen = icon(faPen);
export const Phone = icon(faMobileScreen);
export const QuoteLeft = icon(faQuoteLeft);
export const Reply = icon(faReply);
export const Speech = icon(faComment);
export const Strikethrough = icon(faStrikethrough);
export const Terminal = icon(faTerminal);
export const TextHeight = icon(faTextHeight);
export const Thumbtack = icon(faThumbtack);
export const Underline = icon(faUnderline);
export const Upload = icon(faUpload);
export const UserPen = icon(faUserPen);
export const Video = icon(faVideo);
