import { defineStore } from 'pinia'
import { useReportList } from '../composables/useReportList'
import { useReport } from '../composables/useReport'
import ApiReportRepository from '../infrastructure/ApiReportRepository'

export const useReportStore = defineStore('report', () => {
  const reportList = useReportList(ApiReportRepository)
  const currentReport = useReport(ApiReportRepository)

  const loadReports = async (search?: string) => {
    await reportList.fetchReports(search)
  }

  const loadReport = async (slug: string) => {
    await currentReport.fetchReport(slug)
  }

  const resetPagination = () => {
    currentReport.currentPage.value = 1
  }

  const refreshData = async (slug: string) => {
    await currentReport.fetchReportData(slug)
  }

  const exportCurrentReport = async (slug: string, type: string = 'excel', columns?: string[]) => {
    await currentReport.exportReport(slug, type, columns)
  }

  const executeReportAction = async (slug: string, actionId: string, rowData?: any) => {
    return await currentReport.executeAction(slug, actionId, rowData)
  }

  return {
    reports: reportList.reports,
    filteredReports: reportList.filteredReports,
    groupedReports: reportList.groupedReports,
    categories: reportList.categories,
    selectedCategory: reportList.selectedCategory,
    isLoadingList: reportList.isLoading,
    listSearchQuery: reportList.searchQuery,
    listError: reportList.error,
    listErrorCode: reportList.errorCode,

    currentReport: currentReport.report,
    currentReportData: currentReport.reportData,
    isLoadingReport: currentReport.isLoading,
    isLoadingData: currentReport.isLoadingData,
    isExporting: currentReport.isExporting,
    error: currentReport.error,
    errorCode: currentReport.errorCode,
    errorReason: currentReport.errorReason,
    dataError: currentReport.dataError,
    render_type: currentReport.render_type,

    filters: currentReport.filters,
    currentPage: currentReport.currentPage,
    perPage: currentReport.perPage,
    tabsPagination: currentReport.tabsPagination,
    sortBy: currentReport.sortBy,
    sortDirection: currentReport.sortDirection,
    searchQuery: currentReport.searchQuery,
    hasData: currentReport.hasData,
    totalPages: currentReport.totalPages,
    totalRecords: currentReport.totalRecords,

    loadReports,
    loadReport,
    refreshData,
    resetPagination,
    exportCurrentReport,
    executeReportAction,
    updateFilter: currentReport.updateFilter,
    clearFilters: currentReport.clearFilters,
    changePage: currentReport.changePage,
    changePerPage: currentReport.changePerPage,
    changeSort: currentReport.changeSort,
    changeTabPage: currentReport.changeTabPage,
    changeTabPerPage: currentReport.changeTabPerPage
  }
})
