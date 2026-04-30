document.getElementById('buy_button').addEventListener('click', function() {
    setActiveButton('buy_button');
    updateUrl();
});

document.getElementById('rent_button').addEventListener('click', function() {
    setActiveButton('rent_button');
    updateUrl();
});

setActiveButton('buy_button');

document.getElementById('property_type').addEventListener('input', updateUrl);
document.getElementById('locality').addEventListener('change', updateUrl);

function updateUrl() {
    var resultsPageLink = document.getElementById('search-button').href;
    var newUrl = new URL(resultsPageLink);

    // Get selected values
    var locality = document.getElementById('locality').value;
    var buyOrRent = document.getElementsByClassName('active-buy-or-rent');
    var propertyType = document.getElementById('property_type').value;

    // Set URL parameters
    if (locality) {
        newUrl.searchParams.set('locality', locality);
    } else {
        newUrl.searchParams.delete('locality'); // Reset parameter if blank
    }

    if (buyOrRent.length > 0) {
      var activeBuyOrRent = buyOrRent[0].id;

      if(activeBuyOrRent === 'buy_button') {
        activeBuyOrRent = 'buy';
      } else {
        activeBuyOrRent = 'rent';
      }

      newUrl.searchParams.set('listing_type', activeBuyOrRent);
    } else {
      newUrl.searchParams.delete('listing_type'); // Reset parameter if blank
    }


    if (propertyType) {
        newUrl.searchParams.set('property_type', propertyType);
    } else {
        newUrl.searchParams.delete('property_type'); // Reset parameter if blank
    }

    document.getElementById('search-button').href = newUrl.toString();
}

function setActiveButton(buttonId) {
    document.getElementById('buy_button').classList.remove('active-buy-or-rent');
    document.getElementById('rent_button').classList.remove('active-buy-or-rent');
    document.getElementById(buttonId).classList.add('active-buy-or-rent');
}

const localityEl = document.getElementById('locality');
const localityInput = new Choices(localityEl, {
  removeItemButton: true,
  minItemSearch: 3,
  searchEnabled: true,
  noResultsText: listingsSearch.noResultsText,
  itemSelectText: listingsSearch.itemSelectText,
  position: 'auto',
});
