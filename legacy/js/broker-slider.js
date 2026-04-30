// Add class to last word in staff name
(function ($) {
    $('.staff-name').each(function () {
      var element = $(this);
      var text = element.text().trim();
      var lastSpaceIndex = text.lastIndexOf(' ');

      if (lastSpaceIndex !== -1) {
        var beforeLastWord = text.substring(0, lastSpaceIndex);
        var lastWord = text.substring(lastSpaceIndex + 1);
        element.html(beforeLastWord + ' <span class="last-word">' + lastWord + '</span>');
      }
    });
})(jQuery)
