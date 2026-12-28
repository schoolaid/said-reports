<?php

namespace Said\ReportHub\Traits;

trait ReportFiltersInfoTrait
{
    /**
     * Returns detailed filter configuration by automatically retrieving meta info from each criteria.
     *
     * @return array
     */
    public function getAutoFiltersInfo(): array
    {
        $filters = $this->filters();
        $info = [];

        foreach ($filters as $key => $criteria) {
            if (method_exists($criteria, 'getFilterInfo')) {
                $info[$key] = $criteria->getFilterInfo();
            } else {
                // The default configuration if getFilterInfo is not defined.
                $info[$key] = [
                    'type'  => 'text',
                    'label' => ucfirst(str_replace('_', ' ', $key)),
                ];
            }
        }

        return $info;
    }
}
