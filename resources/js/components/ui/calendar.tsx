import { ChevronLeft, ChevronRight } from "lucide-react"
import * as React from "react"
import { DayPicker } from "react-day-picker"
import type { ChevronProps, DayPickerProps } from "react-day-picker"

import { useTranslation } from "@/hooks/use-translation"
import type { TranslationKey } from "@/lib/i18n"
import { formatDate } from "@/lib/format"
import { cn } from "@/lib/utils"

function CalendarChevron({ orientation, className }: ChevronProps) {
  // DayPicker already swaps the orientation in RTL, so no mirroring here.
  const Icon = orientation === "left" ? ChevronLeft : ChevronRight

  return <Icon aria-hidden="true" className={cn("size-4", className)} />
}

/**
 * A month calendar in the Zawaya style. Month and weekday names come from our
 * translations (Levantine month names in Arabic), digits are always Western,
 * weeks start on Monday, and navigation is mirrored in Arabic.
 */
function Calendar({ className, classNames, ...props }: DayPickerProps) {
  const { t, direction, locale } = useTranslation()

  const month = (date: Date) => t(`dates.months.${date.getMonth() + 1}` as TranslationKey)
  const weekday = (date: Date) => t(`dates.weekdays.${date.getDay()}` as TranslationKey)

  return (
    <DayPicker
      dir={direction}
      lang={locale}
      numerals="latn"
      weekStartsOn={1}
      showOutsideDays
      formatters={{
        formatCaption: (date) => `${month(date)} ${date.getFullYear()}`,
        formatWeekdayName: (date) => t(`dates.weekdays_short.${date.getDay()}` as TranslationKey),
        formatDay: (date) => String(date.getDate()),
      }}
      labels={{
        labelNext: () => t("dates.next_month"),
        labelPrevious: () => t("dates.previous_month"),
        labelWeekday: (date) => weekday(date),
        labelGrid: (date) => `${month(date)} ${date.getFullYear()}`,
        labelDayButton: (date, modifiers) =>
          [weekday(date), formatDate(date), modifiers.today ? t("dates.today") : null].filter(Boolean).join(", "),
      }}
      className={cn("p-3", className)}
      classNames={{
        root: "relative w-fit",
        months: "relative flex flex-col",
        month: "flex flex-col gap-2",
        nav: "absolute inset-x-0 top-0 z-10 flex items-center justify-between",
        button_previous:
          "inline-flex size-9 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/45 focus-visible:outline-none disabled:pointer-events-none disabled:opacity-40 pointer-coarse:size-11",
        button_next:
          "inline-flex size-9 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/45 focus-visible:outline-none disabled:pointer-events-none disabled:opacity-40 pointer-coarse:size-11",
        month_caption: "flex h-9 items-center justify-center px-10 pointer-coarse:h-11",
        caption_label: "text-sm font-semibold text-foreground",
        month_grid: "border-collapse",
        weekdays: "flex",
        weekday: "w-10 pb-1 text-center text-xs font-medium text-muted-foreground pointer-coarse:w-11",
        week: "mt-0.5 flex",
        day: "relative size-10 p-0 text-center text-sm pointer-coarse:size-11",
        day_button:
          "inline-flex size-full items-center justify-center rounded-lg tabular transition-colors outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/45",
        selected:
          "[&>button]:bg-primary [&>button]:font-semibold [&>button]:text-primary-foreground [&>button]:hover:bg-primary",
        today: "[&>button]:font-semibold [&>button]:text-caramel-ink [&>button]:ring-1 [&>button]:ring-caramel-ink/40 [&>button]:ring-inset",
        outside: "text-muted-foreground/60",
        disabled: "pointer-events-none opacity-40",
        hidden: "invisible",
        ...classNames,
      }}
      components={{ Chevron: CalendarChevron }}
      {...props}
    />
  )
}

export { Calendar }
