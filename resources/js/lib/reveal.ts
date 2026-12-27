import type { Directive } from 'vue';

type RevealElement = HTMLElement & { _revealObserver?: IntersectionObserver };

/**
 * v-reveal: o elemento aparece quando entra no ecrã ao fazer scroll (v-reveal.stagger: os filhos, em sequência).
 *
 * O estado escondido só é aplicado aqui, em runtime, e só a elementos que ainda estão abaixo do ecrã:
 * se o script falhar, ou a quem pede menos movimento, a página fica exatamente como foi desenhada.
 */
export const vReveal: Directive<RevealElement> = {
    mounted(el, binding) {
        if (!('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }

        // Já visível ao abrir a página: fica como está
        if (el.getBoundingClientRect().top < window.innerHeight) {
            return;
        }

        el.classList.add('motion-reveal-wait');

        const observer = new IntersectionObserver((entries) => {
            if (!entries.some((entry) => entry.isIntersecting)) {
                return;
            }

            el.classList.remove('motion-reveal-wait');
            el.classList.add(binding.modifiers.stagger ? 'motion-stagger' : 'motion-rise');
            observer.disconnect();
        });

        observer.observe(el);
        el._revealObserver = observer;
    },

    unmounted(el) {
        el._revealObserver?.disconnect();
    },
};
