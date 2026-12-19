import { isValidElement, type ComponentProps, type ReactElement, type ReactNode } from 'react';
import { Menu } from '@base-ui/react/menu';
import { cn } from './cn';

// Public API kept from the Radix version (asChild, onSelect, align, sideOffset, collisionPadding) so consumers do not change.
type AsChild = { asChild?: boolean; children?: ReactNode };
const merge = (asChild: boolean | undefined, children: ReactNode) =>
  asChild && isValidElement(children) ? { render: children as ReactElement<{ children?: ReactNode }>, children: (children.props as { children?: ReactNode }).children } : { children };

export const DropdownMenu = Menu.Root;
export const DropdownMenuRadioGroup = Menu.RadioGroup;
export function DropdownMenuTrigger({ asChild, children, ...props }: Omit<ComponentProps<typeof Menu.Trigger>, 'children' | 'render'> & AsChild) {
  return <Menu.Trigger {...props} {...merge(asChild, children)} />;
}
const item = 'flex min-h-11 cursor-pointer items-center gap-3 rounded-md px-3 text-sm text-ink no-underline outline-none select-none data-[highlighted]:bg-soft data-[checked]:bg-tint data-[checked]:font-semibold [&_svg]:size-4';
type Placement = { align?: 'start' | 'center' | 'end'; side?: 'top' | 'right' | 'bottom' | 'left'; sideOffset?: number; collisionPadding?: number };
export function DropdownMenuContent({ className, align = 'end', side, sideOffset = 6, collisionPadding = 8, ...props }: ComponentProps<typeof Menu.Popup> & Placement) {
  return <Menu.Portal><Menu.Positioner positionMethod="fixed" data-slot="dropdown-positioner" align={align} side={side} sideOffset={sideOffset} collisionPadding={collisionPadding} className="z-50">
    <Menu.Popup data-slot="dropdown" {...props} className={cn('max-h-(--available-height) w-60 overflow-y-auto rounded-xl border border-line bg-surface p-1.5 shadow-xl outline-none', className)} />
  </Menu.Positioner></Menu.Portal>;
}
type ItemExtras = AsChild & { onSelect?: () => void };
export function DropdownMenuItem({ className, asChild, children, onSelect, onClick, ...props }: Omit<ComponentProps<typeof Menu.Item>, 'children' | 'render'> & ItemExtras) {
  return <Menu.Item data-slot="menu-item" {...props} onClick={(e) => { onClick?.(e); onSelect?.(); }} {...merge(asChild, children)} className={cn(item, className)} />;
}
export const DropdownMenuRadioItem = ({ className, ...props }: ComponentProps<typeof Menu.RadioItem>) => <Menu.RadioItem data-slot="menu-item" {...props} className={cn(item, className)} />;
export const DropdownMenuLabel = (props: ComponentProps<'div'>) => <div data-slot="menu-label" role="presentation" {...props} className="px-3 py-1.5 text-xs font-semibold text-muted" />;
export const DropdownMenuSeparator = () => <div data-slot="menu-separator" role="separator" className="my-1 h-px bg-line" />;
