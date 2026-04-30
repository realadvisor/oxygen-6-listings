(function($) {
  'use strict';

  // Initialize Choices.js for select elements
  const localityEl = document.getElementById('locality');
  const propertyTypeEl = document.getElementById('property_type');

  // Initialize Choices for locality select if it exists and is not using Google Places
  if (localityEl && !localityEl.hasAttribute('data-google-places')) {
    new Choices(localityEl, {
      removeItemButton: true,
      minItemSearch: 3,
      searchEnabled: true,
      noResultsText: listingsSearch.noResultsFound,
      itemSelectText: listingsSearch.pressToSelect,
      position: 'auto',
    });
  }

  // Initialize Choices for property type select if it exists
  if (propertyTypeEl) {
    new Choices(propertyTypeEl, {
      removeItemButton: true,
      searchEnabled: true,
      noResultsText: listingsSearch.noResultsFound,
      itemSelectText: listingsSearch.pressToSelect,
      position: 'auto',
    });
  }

  // Initialize Google Places Autocomplete if enabled
  const localitySearch = document.getElementById('locality-search');
  const searchButton = document.getElementById('search-button');

  if (localitySearch && searchButton) {
    const autocomplete = new CustomPlacesAutocomplete();
    
    // Listen for place selection
    localitySearch.addEventListener('placeSelected', function(e) {
      const { viewport, location } = e.detail;
      
      // Store place data as data attributes
      searchButton.dataset.lat = location.lat();
      searchButton.dataset.lng = location.lng();
      searchButton.dataset.neLat = viewport.getNorthEast().lat();
      searchButton.dataset.neLng = viewport.getNorthEast().lng();
      searchButton.dataset.swLat = viewport.getSouthWest().lat();
      searchButton.dataset.swLng = viewport.getSouthWest().lng();
    });

    // Listen for place reset
    localitySearch.addEventListener('placeReset', function() {
      // Clear place data attributes
      delete searchButton.dataset.lat;
      delete searchButton.dataset.lng;
      delete searchButton.dataset.neLat;
      delete searchButton.dataset.neLng;
      delete searchButton.dataset.swLat;
      delete searchButton.dataset.swLng;
    });

    // Handle search button click
    searchButton.addEventListener('click', function(e) {
      e.preventDefault();
      let destinationUrl = new URL(this.href);

      // Check if we're using the same page for both buy and rent
      const useSamePage = this.hasAttribute('data-same-page');

      // If rent is selected and we have separate pages, use rental URL
      if (this.dataset.type === 'rent' && this.dataset.rentalUrl && !useSamePage) {
        destinationUrl = new URL(this.dataset.rentalUrl);
      }

      // If using the same page, add listing type parameter
      if (useSamePage && this.dataset.type) {
        destinationUrl.searchParams.set('listing_type', this.dataset.type);
      }

      // Set page to 1
      destinationUrl.searchParams.set('page', 1);

      // Add place parameters if they exist
      if (this.dataset.lat) {
        destinationUrl.searchParams.set('viewport_ne_lat', this.dataset.neLat);
        destinationUrl.searchParams.set('viewport_ne_lng', this.dataset.neLng);
        destinationUrl.searchParams.set('viewport_sw_lat', this.dataset.swLat);
        destinationUrl.searchParams.set('viewport_sw_lng', this.dataset.swLng);
        destinationUrl.searchParams.set('search_query', localitySearch.value);
        destinationUrl.searchParams.set('order_by', 'nearest');

        // Add zoom level based on the location
        const isGeneva = localitySearch.value.toLowerCase().includes('geneva') ||
        localitySearch.value.toLowerCase().includes('genève');
        destinationUrl.searchParams.set('zoom', isGeneva ? '12' : '11');
      }

      // Add locality parameter if using select dropdown
      const localitySelect = document.getElementById('locality');
      if (localitySelect && localitySelect.value) {
        destinationUrl.searchParams.set('locality', localitySelect.value);
      }

      // Add property type parameter if selected
      const propertyTypeSelect = document.getElementById('property_type');
      if (propertyTypeSelect && propertyTypeSelect.value) {
        destinationUrl.searchParams.set('property_type', propertyTypeSelect.value);
      }

      window.location.href = destinationUrl.toString();
    });
  }

  // Handle buy/rent buttons if they exist
  const buyButton = document.getElementById('buy_button');
  const rentButton = document.getElementById('rent_button');

  if (buyButton && rentButton && searchButton) {
    buyButton.addEventListener('click', function() {
      buyButton.classList.add('active');
      rentButton.classList.remove('active');
      searchButton.dataset.type = 'buy';
    });

    rentButton.addEventListener('click', function() {
      rentButton.classList.add('active');
      buyButton.classList.remove('active');
      searchButton.dataset.type = 'rent';
    });

    // Set initial active state and type
    buyButton.classList.add('active');
    searchButton.dataset.type = 'buy';
  }
})(jQuery); 