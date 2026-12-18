import { onMounted, onUnmounted, type Ref } from 'vue';
import gsap from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';

gsap.registerPlugin(ScrollTrigger);

/**
 * Attaches GSAP ScrollTrigger reveal, stagger, and parallax scroll animations
 * within a component container while respecting prefers-reduced-motion.
 */
export function useScrollEffects(rootRef: Ref<HTMLElement | null>) {
    let ctx: gsap.Context | null = null;

    function bindAnimations(): void {
        if (typeof window === 'undefined' || !rootRef.value) return;
        const reduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
        if (reduced) return;

        const el = rootRef.value;
        if (!ctx) {
            ctx = gsap.context(() => {}, el);
        }

        ctx.add(() => {
            const reveals = el.querySelectorAll<HTMLElement>('.scroll-reveal:not([data-scroll-bound])');
            reveals.forEach((node) => {
                node.dataset.scrollBound = '1';
                gsap.from(node, {
                    y: 34,
                    opacity: 0,
                    duration: 0.75,
                    ease: 'power3.out',
                    clearProps: 'transform,opacity',
                    scrollTrigger: {
                        trigger: node,
                        start: 'top 86%',
                        once: true,
                    },
                });
            });

            const staggerGroups = el.querySelectorAll<HTMLElement>('.scroll-stagger-group:not([data-scroll-bound])');
            staggerGroups.forEach((group) => {
                const children = group.querySelectorAll<HTMLElement>('.scroll-stagger-item');
                if (children.length === 0) return;

                group.dataset.scrollBound = '1';
                gsap.from(children, {
                    y: 28,
                    scale: 0.97,
                    opacity: 0,
                    duration: 0.65,
                    stagger: 0.09,
                    ease: 'power3.out',
                    clearProps: 'transform,opacity',
                    scrollTrigger: {
                        trigger: group,
                        start: 'top 85%',
                        once: true,
                    },
                });
            });

            const parallaxItems = el.querySelectorAll<HTMLElement>('.scroll-parallax:not([data-scroll-bound])');
            parallaxItems.forEach((node) => {
                node.dataset.scrollBound = '1';
                gsap.to(node, {
                    yPercent: -8,
                    ease: 'none',
                    scrollTrigger: {
                        trigger: node,
                        start: 'top bottom',
                        end: 'bottom top',
                        scrub: true,
                    },
                });
            });
        });

        ScrollTrigger.refresh();
    }

    onMounted(() => {
        bindAnimations();
    });

    onUnmounted(() => {
        ctx?.revert();
        ctx = null;
    });

    return { refresh: bindAnimations };
}
