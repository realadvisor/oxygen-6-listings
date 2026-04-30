document.addEventListener('DOMContentLoaded', function() {
    const tooltip = document.getElementById('price-range-tooltip');
    const priceIndicators = document.querySelectorAll('.price-indicator');
    const isMobile = () => window.innerWidth <= 991;

    if (!tooltip || !priceIndicators.length) return;

    // Add close button to tooltip for mobile
    const closeButton = document.createElement('button');
    closeButton.className = 'tooltip-close';
    closeButton.innerHTML = '×';
    closeButton.setAttribute('aria-label', 'Close');
    tooltip.insertBefore(closeButton, tooltip.firstChild);

    function showMobileTooltip() {
        tooltip.classList.add('mobile-tooltip');
        tooltip.style.display = 'block';
        document.body.classList.add('tooltip-modal-open');
    }

    function hideMobileTooltip() {
        tooltip.classList.remove('mobile-tooltip');
        tooltip.style.display = 'none';
        document.body.classList.remove('tooltip-modal-open');
    }

    function showDesktopTooltip(rect) {
        tooltip.classList.remove('mobile-tooltip');
        tooltip.style.display = 'block';

        // Position the tooltip above the price indicator
        tooltip.style.top = (rect.top - tooltip.offsetHeight - 10) + 'px';
        tooltip.style.left = (rect.left + (rect.width / 2) - (tooltip.offsetWidth / 2)) + 'px';

        // Keep tooltip within viewport
        const tooltipRect = tooltip.getBoundingClientRect();
        if (tooltipRect.left < 0) {
            tooltip.style.left = '10px';
        } else if (tooltipRect.right > window.innerWidth) {
            tooltip.style.left = (window.innerWidth - tooltipRect.width - 10) + 'px';
        }
        if (tooltipRect.top < 0) {
            tooltip.style.top = (rect.bottom + 10) + 'px';
        }
    }

    priceIndicators.forEach(indicator => {
        // Handle desktop hover
        indicator.addEventListener('mouseenter', (e) => {
            if (!isMobile()) {
                showDesktopTooltip(e.target.getBoundingClientRect());
            }
        });

        indicator.addEventListener('mouseleave', (e) => {
            if (!isMobile()) {
                const relatedTarget = e.relatedTarget;
                if (!tooltip.contains(relatedTarget)) {
                    tooltip.style.display = 'none';
                }
            }
        });

        // Handle mobile click
        indicator.addEventListener('click', (e) => {
            if (isMobile()) {
                e.preventDefault();
                showMobileTooltip();
            }
        });
    });

    // Handle close button click
    closeButton.addEventListener('click', () => {
        hideMobileTooltip();
    });

    // Handle click outside
    document.addEventListener('click', (e) => {
        if (isMobile() &&
            tooltip.style.display === 'block' &&
            !tooltip.contains(e.target) &&
            !Array.from(priceIndicators).some(indicator => indicator.contains(e.target))) {
            hideMobileTooltip();
        }
    });

    // Handle desktop tooltip mouseleave
    tooltip.addEventListener('mouseleave', () => {
        if (!isMobile()) {
            tooltip.style.display = 'none';
        }
    });

    // Handle resize events
    let resizeTimer;
    window.addEventListener('resize', () => {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(() => {
            if (tooltip.style.display === 'block') {
                if (isMobile()) {
                    showMobileTooltip();
                } else {
                    tooltip.style.display = 'none';
                }
            }
        }, 250);
    });
});
