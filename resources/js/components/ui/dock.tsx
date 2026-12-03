import { cn } from '@/lib/utils';
import { motion, useMotionValue, useReducedMotion, useSpring, useTransform, type MotionValue } from 'framer-motion';
import { createContext, useContext, useRef, type ReactNode } from 'react';

const DockContext = createContext<{ pointer: MotionValue<number>; disabled: boolean; collapsed: boolean } | null>(null);
const ItemContext = createContext<MotionValue<number> | null>(null);

export function Dock({ children, disabled = false, collapsed = false }: { children: ReactNode; disabled?: boolean; collapsed?: boolean }) {
    const pointer = useMotionValue(Infinity);
    const reduced = useReducedMotion() ?? false;
    return (
        <DockContext.Provider value={{ pointer, disabled: disabled || reduced, collapsed }}>
            <div
                onPointerMove={(event) => {
                    if (event.pointerType === 'mouse') pointer.set(event.clientY);
                }}
                onPointerLeave={() => pointer.set(Infinity)}
                onWheel={() => pointer.set(Infinity)}
            >
                {children}
            </div>
        </DockContext.Provider>
    );
}

function useDock() {
    const context = useContext(DockContext);
    if (!context) throw new Error('DockItem debe estar dentro de Dock.');
    return context;
}

export function DockItem({ children }: { children: ReactNode }) {
    const { pointer, disabled, collapsed } = useDock();
    const ref = useRef<HTMLDivElement>(null);
    const focused = useMotionValue(0);
    const target = useTransform(() => {
        const position = pointer.get();
        const focus = focused.get();
        const rect = ref.current?.getBoundingClientRect();
        if (disabled) return 0;
        if (focus) return 1;
        return rect ? Math.max(0, 1 - Math.abs(position - rect.top - rect.height / 2) / 90) : 0;
    });
    const proximity = useSpring(target, { mass: 0.1, stiffness: 170, damping: 18 });
    const x = useTransform(proximity, (value) => (collapsed ? 0 : value * 3));
    return (
        <motion.div ref={ref} style={{ x: disabled ? 0 : x }} className="w-full min-w-0" onFocus={() => focused.set(1)} onBlur={() => focused.set(0)}>
            <ItemContext.Provider value={proximity}>{children}</ItemContext.Provider>
        </motion.div>
    );
}

function useProximity() {
    const value = useContext(ItemContext);
    if (!value) throw new Error('DockIcon debe estar dentro de DockItem.');
    return value;
}

export function DockIcon({ children, className }: { children: ReactNode; className?: string }) {
    const proximity = useProximity();
    const { disabled } = useDock();
    const scale = useTransform(proximity, (value) => 1 + value * 0.35);
    return (
        <motion.span
            aria-hidden="true"
            style={{ scale: disabled ? 1 : scale }}
            className={cn('flex size-6 shrink-0 items-center justify-center rounded-lg [&_svg]:size-[18px]', className)}
        >
            {children}
        </motion.span>
    );
}

export function DockLabel({ children }: { children: ReactNode }) {
    return <span className="truncate group-data-[collapsible=icon]:hidden">{children}</span>;
}
