import type { InjectionKey, Ref } from "vue"
import { cva, type VariantProps } from "class-variance-authority"

export const tabsListVariants = cva("relative inline-flex w-fit items-center justify-start", {
  variants: {
    variant: {
      underline: "text-muted-foreground h-8 gap-5 border-b border-border",
      segmented: "h-9 gap-0.5 rounded-md border border-border bg-card p-0.5",
      // Estilo carpeta: la pestaña activa se abre hacia el panel; usar con <TabsContent boxed>.
      folder: "w-full items-end gap-0.5 rounded-t-lg border border-b-0 border-border bg-muted px-[5px] pt-[5px] text-muted-foreground shadow-[inset_0_-1px_0_var(--border)]",
    },
  },
  defaultVariants: { variant: "underline" },
})

export const tabsTriggerVariants = cva(
  "group relative inline-flex h-full items-center justify-center gap-1.5 text-sm font-medium whitespace-nowrap transition-colors focus-visible:outline-none disabled:pointer-events-none disabled:opacity-50 [&_svg]:pointer-events-none [&_svg]:shrink-0 [&_svg:not([class*='size-'])]:size-4",
  {
    variants: {
      variant: {
        underline: "px-1 rounded-sm focus-visible:ring-2 focus-visible:ring-ring text-muted-foreground hover:text-foreground focus-visible:text-foreground data-[state=active]:text-foreground after:pointer-events-none after:absolute after:inset-x-0 after:-bottom-px after:h-0.5 after:rounded-full after:bg-primary after:opacity-0 after:transition-opacity after:duration-200 data-[state=inactive]:hover:after:opacity-30",
        folder: "-mb-px h-9 rounded-t-[5px] border border-transparent px-3.5 text-[13px] text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring/70 data-[state=active]:border-border data-[state=active]:border-b-background data-[state=active]:bg-background data-[state=active]:font-semibold data-[state=active]:text-foreground data-[state=active]:before:absolute data-[state=active]:before:inset-x-2.5 data-[state=active]:before:top-0 data-[state=active]:before:h-0.5 data-[state=active]:before:rounded-b-sm data-[state=active]:before:bg-primary",
        segmented: "rounded-[5px] px-3 text-muted-foreground hover:text-foreground data-[state=active]:bg-muted data-[state=active]:text-foreground data-[state=active]:font-semibold focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring",
      },
    },
    defaultVariants: { variant: "underline" },
  },
)

export type TabsVariant = NonNullable<VariantProps<typeof tabsListVariants>["variant"]>
export const TABS_VARIANT_KEY: InjectionKey<Ref<TabsVariant>> = Symbol("tabs-variant")
