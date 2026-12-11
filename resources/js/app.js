import Alpine from 'alpinejs';
import { createIcons } from 'lucide';
import {
    Home, Ticket, SquareCheck, Layers, Zap, BarChart3, BarChart2, BarChart, TrendingUp, Bell, Search, ChevronRight, ChevronLeft, Menu, Check, X, Plus,
    Pencil, Star, UserPlus, CircleCheck, CodeXml, Settings, Users, Activity, Flag, Eye, Calendar, FileText, File, ExternalLink, PlusCircle, MessageCircle,
    CheckCircle, PlayCircle, XCircle, Clock, AlertTriangle, Clipboard, ClipboardCheck, ClipboardList, Ban, Flame, Target, Laptop, Timer, ListChecks,
    CornerUpRight, Gauge, User, AtSign, ArrowLeftRight, Filter, Loader, Circle, Info, Rocket, Trash2, Download, MessageSquare, LogOut, Languages, Shield,
    KeyRound, Send, Undo2, Archive, ChevronDown, Paperclip, Link, Upload,
} from 'lucide';
import './charts';
import './rich-editor';

const icons = {
    Home, Ticket, SquareCheck, Layers, Zap, BarChart3, BarChart2, BarChart, TrendingUp, Bell, Search, ChevronRight, ChevronLeft, Menu, Check, X, Plus,
    Pencil, Star, UserPlus, CircleCheck, CodeXml, Settings, Users, Activity, Flag, Eye, Calendar, FileText, File, ExternalLink, PlusCircle, MessageCircle,
    CheckCircle, PlayCircle, XCircle, Clock, AlertTriangle, Clipboard, ClipboardCheck, ClipboardList, Ban, Flame, Target, Laptop, Timer, ListChecks,
    CornerUpRight, Gauge, User, AtSign, ArrowLeftRight, Filter, Loader, Circle, Info, Rocket, Trash2, Download, MessageSquare, LogOut, Languages, Shield,
    KeyRound, Send, Undo2, Archive, ChevronDown, Paperclip, Link, Upload,
};

window.Alpine = Alpine;

/** Turns <i data-lucide="name"> placeholders into inline SVG icons. */
window.renderIcons = () => createIcons({ icons, attrs: { 'stroke-width': 2 } });

document.addEventListener('alpine:initialized', () => window.renderIcons());
Alpine.start();
