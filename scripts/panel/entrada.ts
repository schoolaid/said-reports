// La entrada de una app mínima: toma del paquete sus dos puntos de entrada, por `exports`.
import './estilos.css'
import { createReports, reportRoutes } from '@schoolaid/reports-vue'
import { reportBuilder, withReportBuilder } from '@schoolaid/reports-vue/builder'

Object.assign(window, { reportes: { createReports, reportRoutes, reportBuilder, withReportBuilder } })
