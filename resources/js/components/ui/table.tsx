import * as React from "react"

import { cn } from "@/lib/utils"

/**
 * Tracks whether a horizontally scrollable element has hidden content at its
 * inline-start or inline-end. Works in RTL, where scrollLeft is negative.
 */
function useScrollEdges() {
  const ref = React.useRef<HTMLDivElement>(null)
  const [edges, setEdges] = React.useState({ start: false, end: false })

  React.useEffect(() => {
    const element = ref.current

    if (!element) {
      return
    }

    const update = () => {
      const offset = Math.abs(element.scrollLeft)
      const max = element.scrollWidth - element.clientWidth

      setEdges({ start: offset > 1, end: max - offset > 1 })
    }

    update()
    element.addEventListener("scroll", update, { passive: true })
    const observer = new ResizeObserver(update)
    observer.observe(element)

    return () => {
      element.removeEventListener("scroll", update)
      observer.disconnect()
    }
  }, [])

  return { ref, edges }
}

function Table({ className, ...props }: React.ComponentProps<"table">) {
  const { ref, edges } = useScrollEdges()

  return (
    <div
      ref={ref}
      data-slot="table-container"
      data-scroll-start={edges.start || undefined}
      data-scroll-end={edges.end || undefined}
      className={cn(
        "relative w-full overflow-x-auto overscroll-x-contain",
        // Fade the edge that has more columns, so a cut-off column reads as scrollable.
        "data-[scroll-end]:[--fade-end:2.5rem] data-[scroll-start]:[--fade-start:2.5rem]",
        "[mask-image:linear-gradient(to_var(--fade-dir,right),transparent,black_var(--fade-start,0px),black_calc(100%_-_var(--fade-end,0px)),transparent)]",
        "rtl:[--fade-dir:left]"
      )}
    >
      <table
        data-slot="table"
        className={cn("tabular w-full caption-bottom text-sm", className)}
        {...props}
      />
    </div>
  )
}

function TableHeader({ className, ...props }: React.ComponentProps<"thead">) {
  return (
    <thead
      data-slot="table-header"
      className={cn("bg-muted/60 [&_tr]:border-b", className)}
      {...props}
    />
  )
}

function TableBody({ className, ...props }: React.ComponentProps<"tbody">) {
  return (
    <tbody
      data-slot="table-body"
      className={cn("[&_tr:last-child]:border-0", className)}
      {...props}
    />
  )
}

function TableFooter({ className, ...props }: React.ComponentProps<"tfoot">) {
  return (
    <tfoot
      data-slot="table-footer"
      className={cn(
        "border-t bg-muted/60 font-medium [&>tr]:last:border-b-0",
        className
      )}
      {...props}
    />
  )
}

function TableRow({ className, ...props }: React.ComponentProps<"tr">) {
  return (
    <tr
      data-slot="table-row"
      className={cn(
        "border-b transition-colors duration-150 hover:bg-accent/45 data-[state=selected]:bg-accent",
        className
      )}
      {...props}
    />
  )
}

function TableHead({ className, ...props }: React.ComponentProps<"th">) {
  return (
    <th
      data-slot="table-head"
      className={cn(
        "h-11 px-4 text-start align-middle text-xs font-semibold whitespace-nowrap text-muted-foreground [&:has([role=checkbox])]:pe-0",
        className
      )}
      {...props}
    />
  )
}

function TableCell({ className, ...props }: React.ComponentProps<"td">) {
  return (
    <td
      data-slot="table-cell"
      className={cn(
        "h-14 px-4 align-middle whitespace-nowrap [&:has([role=checkbox])]:pe-0",
        className
      )}
      {...props}
    />
  )
}

function TableCaption({
  className,
  ...props
}: React.ComponentProps<"caption">) {
  return (
    <caption
      data-slot="table-caption"
      className={cn("mt-4 text-sm text-muted-foreground", className)}
      {...props}
    />
  )
}

export {
  Table,
  TableHeader,
  TableBody,
  TableFooter,
  TableHead,
  TableRow,
  TableCell,
  TableCaption,
}
