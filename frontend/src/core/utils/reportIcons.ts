import type { Component } from 'vue'
import {
  Activity,
  ArrowLeftRight,
  Banknote,
  BarChart,
  Bot,
  Boxes,
  Calculator,
  ChartColumn,
  ClipboardCheck,
  Clock,
  CreditCard,
  FileSpreadsheet,
  FileText,
  FileWarning,
  GraduationCap,
  HandCoins,
  Hourglass,
  LayoutGrid,
  Link2,
  List,
  MapPin,
  PackageOpen,
  PieChart,
  Receipt,
  ReceiptText,
  RefreshCw,
  Scale,
  ShoppingBasket,
  Table2,
  TrendingUp,
  User,
  UserCheck,
  Users
} from 'lucide-vue-next'

/** El API nombra los iconos como en FontAwesome (`fa-*`); aquí cada uno es un dibujo de lucide. */
const ICONS: Record<string, Component> = {
  'fa-activity': Activity,
  'fa-basket-shopping': ShoppingBasket,
  'fa-box-open': PackageOpen,
  'fa-boxes-stacked': Boxes,
  'fa-calculator': Calculator,
  'fa-chart-bar': BarChart,
  'fa-chart-column': ChartColumn,
  'fa-chart-line': TrendingUp,
  'fa-chart-pie': PieChart,
  'fa-clipboard-check': ClipboardCheck,
  'fa-credit-card': CreditCard,
  'fa-exchange-alt': ArrowLeftRight,
  'fa-file': FileText,
  'fa-file-circle-exclamation': FileWarning,
  'fa-file-excel': FileSpreadsheet,
  'fa-file-invoice': Receipt,
  'fa-file-invoice-dollar': ReceiptText,
  'fa-graduation-cap': GraduationCap,
  'fa-hand-holding-usd': HandCoins,
  'fa-hourglass-half': Hourglass,
  'fa-link': Link2,
  'fa-list-ul': List,
  'fa-map-marker': MapPin,
  'fa-money-bill-wave': Banknote,
  'fa-robot': Bot,
  'fa-rotate': RefreshCw,
  'fa-scale-balanced': Scale,
  'fa-scale-unbalanced': Scale,
  'fa-table': Table2,
  'fa-th-large': LayoutGrid,
  'fa-user': User,
  'fa-user-check': UserCheck,
  'fa-user-clock': Clock,
  'fa-user-graduate': GraduationCap,
  'fa-users': Users
}

/** El dibujo de un icono conocido, con o sin prefijo de estilo (`fas fa-users`). */
export const knownReportIcon = (name?: string | null): Component | undefined => {
  const key = name?.split(/\s+/).find((part) => Object.prototype.hasOwnProperty.call(ICONS, part))
  return key ? ICONS[key] : undefined
}

/** El icono de un reporte; sin nombre o sin dibujo, el genérico de archivo. */
export const reportIcon = (name?: string): Component => knownReportIcon(name) ?? FileText
