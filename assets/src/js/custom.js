jQuery(function ($) {
    const CHARACTER_LIMIT = 320;
    const BREAKPOINT = 768; // Screen width breakpoint
    const DESCRIPTION_SELECTOR = '.listing-description'; // Adjust as needed

    // Function to handle truncation and add 'Read more' functionality
    function handleDescriptions() {
      $(DESCRIPTION_SELECTOR).each(function () {
        const $desc = $(this);

        // Avoid processing if already truncated
        if ($desc.data('original-html')) return;

        const fullHtml = $desc.html().trim(); // Preserve full HTML
        const fullText = $desc.text().trim(); // Plain text for truncation

        if (fullText.length > CHARACTER_LIMIT) {
          const truncatedText = fullText.substring(0, CHARACTER_LIMIT) + '...';

          // Save the original HTML content
          $desc.data('original-html', fullHtml);

          // Add truncated text and 'Read more' link
          $desc.html(`
                        <span class="truncated">${truncatedText}</span>
                        <span class="full-text" style="display: none;">${fullHtml}</span>
                        <a href="#" class="read-more">${BrokersitesData.readMore}</a>
                    `);

          // Toggle functionality for 'Read more' link
          $desc.find('.read-more').on('click', function (e) {
            e.preventDefault();
            const $link = $(this);
            const $fullText = $desc.find('.full-text');
            const $truncated = $desc.find('.truncated');

            if ($fullText.is(':visible')) {
              $fullText.hide();
              $truncated.show();
              $link.text(BrokersitesData.readMore);
            } else {
              $fullText.show();
              $truncated.hide();
              $link.text(BrokersitesData.readLess);
            }
          });
        }
      });
    }

    // Function to reset descriptions to original HTML
    function resetDescriptions() {
      $(DESCRIPTION_SELECTOR).each(function () {
        const $desc = $(this);

        // Restore original HTML if truncated
        if ($desc.data('original-html')) {
          $desc.html($desc.data('original-html'));
          $desc.removeData('original-html');
        }
      });
    }

    // Function to check screen width and apply/remove truncation
    function checkScreenWidth() {
      if ($(window).width() < BREAKPOINT) {
        handleDescriptions(); // Apply truncation
      } else {
        resetDescriptions(); // Remove truncation
      }
    }

    // Initial check
    checkScreenWidth();

    // Listen for window resize events
    $(window).on('resize', function () {
      checkScreenWidth();
    });
});
