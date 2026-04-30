(function ($, axios) {
  'use strict';

  const listingResults = document.getElementById('listing-results');
  const contentType = listingResults ? listingResults.dataset.contentType : 'listings';
  const defaultListingStatus = listingResults ? listingResults.dataset.defaultListingStatus : '';
  const defaultOrderBy = listingResults ? listingResults.dataset.defaultOrderBy : '';
  const defaultPostsPerPage = listingResults ? listingResults.dataset.postsPerPage : '40';
  const urlParams = new URLSearchParams(window.location.search);
  ensureListingStatus(urlParams);
  ensureOrderBy(urlParams);
  ensurePostsPerPage(urlParams);

  const resultsContainer = document.getElementById('results');
  const paginationContainer = document.getElementById('pagination');
  const totalsText = document.getElementById('totals-text');
  let mapLoaded = false;
  let mapNeedsUpdating = false;
  let updateTimeout = null;
  let isUpdating = false;
  let isMapUpdating = false;
  let lastUpdateTimestamp = 0;
  const UPDATE_COOLDOWN = 250; // Reduced from 500ms to 250ms for better responsiveness

  // Add state tracking at the top of the file, after 'use strict';
  const InitializationState = {
    isInitialLoad: true,
    hasSetInitialViewport: false,
    initialParamsSet: false,
    hasLoadedListings: false,
    hasLoadedMap: false,
    hasSetUrlParams: false,
    isFirstLoad: true
  };

  // Add data caching and state management
  const ListingsState = {
    cache: new Map(),
    currentPage: 1,
    isUpdating: false,
    lastUpdateTimestamp: 0,
    pendingUpdate: null,
    initialListingsData: null,
    initialCenter: null,

    getCached(key) {
      const cached = this.cache.get(key);
      if (cached && Date.now() - cached.timestamp < 300000) { // 5 minute cache
        return cached.data;
      }
      return null;
    },

    setCached(key, data) {
      this.cache.set(key, {
        data,
        timestamp: Date.now()
      });
    },

    clearCache() {
      this.cache.clear();
    }
  };

  // Get map element and its dataset values
  const mapEl = document.getElementById('map');
  const DEFAULT_CENTER = {
    lat: mapEl ? Number(mapEl.dataset.mapLatitude) || 46.8182 : 46.8182,
    lng: mapEl ? Number(mapEl.dataset.mapLongitude) || 8.2275 : 8.2275
  };
  const DEFAULT_ZOOM = mapEl ? Number(mapEl.dataset.mapZoom) || 11 : 11;

  // Helper function to calculate viewport bounds from center and zoom
  function calculateViewportFromZoom(center, zoom) {
    // At zoom level 0, one tile covers 256 pixels = 360 degrees
    // At each subsequent zoom level, degrees per pixel is divided by 2
    const pixelsPerDegree = Math.pow(2, zoom) / 360;

    // Approximate viewport size (adjust these based on your needs)
    const viewportWidth = window.innerWidth;
    const viewportHeight = window.innerHeight;

    // Calculate the degrees for the viewport
    const degreesLng = viewportWidth / pixelsPerDegree;
    const degreesLat = viewportHeight / pixelsPerDegree;

    return {
      ne: {
        lat: center.lat + (degreesLat / 2),
        lng: center.lng + (degreesLng / 2)
      },
      sw: {
        lat: center.lat - (degreesLat / 2),
        lng: center.lng - (degreesLng / 2)
      }
    };
  }

  // Function to get the correct endpoint URL
  function getEndpointUrl() {
    if (contentType === 'developments') {
      return listingsSearch.developments_rest_url;
    } else if (contentType === 'rent' || contentType === 'both') {
      return listingsSearch.rentals_rest_url || listingsSearch.listings_rest_url;
    }
    return listingsSearch.listings_rest_url;
  }

  function ensureListingStatus(params) {
    if (defaultListingStatus && !params.has('listing_status')) {
      params.set('listing_status', defaultListingStatus);
    }
  }

  function ensureOrderBy(params) {
    if (defaultOrderBy && !params.has('order_by')) {
      params.set('order_by', defaultOrderBy);
    }
  }

  function ensurePostsPerPage(params) {
    if (defaultPostsPerPage && !params.has('posts_per_page')) {
      params.set('posts_per_page', defaultPostsPerPage);
    }
  }

  // Add state management for updates
  const UpdateState = {
    isUpdating: false,
    lastUpdateTimestamp: 0,
    pendingUpdate: null,
    UPDATE_COOLDOWN: 250, // Reduced from 500ms to 250ms for better responsiveness

    canUpdate(forceUpdate = false) {
      const now = Date.now();
      return forceUpdate || (!this.isUpdating && (now - this.lastUpdateTimestamp >= this.UPDATE_COOLDOWN));
    },

    scheduleUpdate(updateFn) {
      if (this.pendingUpdate) {
        clearTimeout(this.pendingUpdate);
      }

      this.pendingUpdate = setTimeout(() => {
        this.pendingUpdate = null;
        updateFn();
      }, this.UPDATE_COOLDOWN);
    }
  };

  function harmonizeStaticFilterLabels() {
    if (!window.listingsSearch) return;

    const ui = window.listingsSearch.ui || {};

    const toggleFiltersButton = document.getElementById('toggle-filters');
    if (toggleFiltersButton && ui.advanced_filters) {
      const textNode = Array.from(toggleFiltersButton.childNodes).find(function(node) {
        return node.nodeType === Node.TEXT_NODE && node.textContent.trim().length > 0;
      });
      if (textNode) {
        textNode.textContent = ui.advanced_filters + ' ';
      }
    }

    document.querySelectorAll('.view-toggle-btn.list-view').forEach(function(btn) {
      if (ui.list) btn.textContent = ui.list;
    });
    document.querySelectorAll('.view-toggle-btn.map-view').forEach(function(btn) {
      if (ui.map) btn.textContent = ui.map;
    });

    const listingType = document.getElementById('listing_type');
    if (listingType) {
      Array.from(listingType.options).forEach(function(option) {
        if (option.value === 'buy' && ui.buy) option.text = ui.buy;
        if (option.value === 'rent' && ui.rent) option.text = ui.rent;
      });
    }

    const listingStatus = document.getElementById('listing_status');
    if (listingStatus) {
      const showReserved = window.listingsSearch.show_reserved_listings === 'true';
      const showSold = window.listingsSearch.show_sold_listings === 'true';

      Array.from(listingStatus.options).forEach(function(option) {
        if (option.value === 'available' && ui.available) option.text = ui.available;
        if (option.value === 'reserved' && ui.reserved) option.text = ui.reserved;
        if (option.value === 'sold' && ui.sold) option.text = ui.sold;
      });

      if (!showReserved) {
        const reservedOption = listingStatus.querySelector('option[value="reserved"]');
        if (reservedOption) reservedOption.remove();
      }
      if (!showSold) {
        const soldOption = listingStatus.querySelector('option[value="sold"]');
        if (soldOption) soldOption.remove();
      }
    }
  }

  function updateListings(page = 1, forceUpdate = false) {
    if (!UpdateState.canUpdate(forceUpdate)) {
      return Promise.resolve();
    }

    UpdateState.isUpdating = true;
    document.body.classList.add('loading');

    var urlParams = new URLSearchParams(window.location.search);
    ensureListingStatus(urlParams);
    ensureOrderBy(urlParams);
    ensurePostsPerPage(urlParams);
    urlParams.set('paged', page);

    // Set search_type parameter before any cache checks
    if (contentType === 'developments') {
        urlParams.set('search_type', 'development');
    }

    // Set listing type based on content type (only if not explicitly set by filter)
    if (contentType === 'rent' || contentType === 'both') {
    if (!urlParams.has('listing_type')) {
            urlParams.set('listing_type', contentType === 'rent' ? 'rent' : 'rent, buy');
        }
    }

    // Update URL with new page number
    var newUrl = window.location.pathname + '?' + urlParams.toString() + window.location.hash;
    history.pushState(null, '', newUrl);

    const cacheKey = `${urlParams.toString()}-${page}`;
    const cachedData = ListingsState.getCached(cacheKey);

    if (cachedData && !forceUpdate) {
      UpdateState.isUpdating = false;
      return Promise.resolve(updateUI(cachedData)).then(() => {
        // Scroll to top of results after UI update
        const resultsContainer = document.getElementById('results');
        if (resultsContainer) {
          resultsContainer.scrollIntoView({
            behavior: 'smooth',
            block: 'start'
          });
        }
        // Re-initialize pagination after content update
        initializePagination();
      });
    }

    return fetch(`${getEndpointUrl()}?${urlParams.toString()}`)
      .then(response => {
        if (!response.ok) {
          throw new Error('Network response was not ok');
        }
        return response.json();
      })
      .then(data => {
        ListingsState.setCached(cacheKey, data);
        return updateUI(data);
      })
      .then(() => {
        // Scroll to top of results after UI update
        const resultsContainer = document.getElementById('results');
        // Re-initialize pagination after content update
        initializePagination();
      })
      .catch(error => {
        console.error('Error updating listings:', error);
        if (error?.name !== 'CanceledError') {
          document.body.classList.remove('loading');
        }
        throw error;
      })
      .finally(() => {
        UpdateState.isUpdating = false;
        if (!document.body.classList.contains('map-loading')) {
          document.body.classList.remove('loading');
        }
      });
  }

  function updateUI(data) {
    const resultsContainer = document.getElementById('results');
    const paginationContainer = document.getElementById('pagination');
    const totalsTextContainer = document.getElementById('totals-text');

    if (resultsContainer) {
      resultsContainer.innerHTML = data.results.map(listing => listingCard(listing)).join('');
    }

    if (paginationContainer) {
      paginationContainer.innerHTML = data.pagination;
    }

    if (totalsTextContainer) {
      totalsTextContainer.innerHTML = data.totals_text;
    }

    if (window.raMapFunctions?.updateMarkers) {
      window.raMapFunctions.updateMarkers(data.results);
    }

    return data;
  }

  function updateListingsWithViewport(bounds, searchQuery = '') {
    if (!bounds) {
        return Promise.resolve();
    }

    const urlParams = new URLSearchParams(window.location.search);
    ensureListingStatus(urlParams);
    ensureOrderBy(urlParams);
    ensurePostsPerPage(urlParams);
    const listingsContainer = document.querySelector('.listings-container');
    const isMapHidden = listingsContainer?.classList.contains('map-hidden');

    urlParams.set('viewport_ne_lat', bounds.getNorthEast().lat());
    urlParams.set('viewport_ne_lng', bounds.getNorthEast().lng());
    urlParams.set('viewport_sw_lat', bounds.getSouthWest().lat());
    urlParams.set('viewport_sw_lng', bounds.getSouthWest().lng());

    if (searchQuery) {
        urlParams.set('search_query', searchQuery);
    }

    history.replaceState(null, '', `?${urlParams.toString()}`);

    return updateListings(1, true).then(() => {
        // Only update markers if map is visible
        if (!isMapHidden && mapLoaded) {
            return getMarkers();
        }
    });
  }

  function getMarkers() {
    document.body.classList.add('map-loading');

    const urlParams = new URLSearchParams(window.location.search);
    ensureListingStatus(urlParams);
    ensureOrderBy(urlParams);
    ensurePostsPerPage(urlParams);

    // Ensure we're not in list view when fetching markers
    if (document.querySelector('.listings-container.map-hidden')) {
        document.body.classList.remove('map-loading');
        return Promise.resolve();
    }

    // Set listing type based on content type (only if not explicitly set by filter)
    if (contentType === 'rent' || contentType === 'both') {
    if (!urlParams.has('listing_type')) {
            urlParams.set('listing_type', contentType === 'rent' ? 'rent' : 'rent, buy');
        }
    }

    return fetch(`/wp-json/ra/v1/markers?${urlParams.toString()}`)
        .then(response => {
            if (!response.ok) {
                throw new Error('Network response was not ok');
            }
            return response.json();
        })
        .then(data => {
            if (window.raMapFunctions?.updateMarkers) {
                return window.raMapFunctions.updateMarkers(data);
            }
        })
        .catch(error => {
            throw error;
        })
        .finally(() => {
            document.body.classList.remove('map-loading');
        });
  }

  function updateTotalsText(total) {
    if (totalsText) {
      if (total > 0) {
        totalsText.textContent = listingsSearch.listings_found_text.replace('%s', total);
      } else {
        totalsText.textContent = listingsSearch.no_listings_found_text;
      }
    }
  }

  // Optimize filter initialization
  function initializeFilters() {
    var choicesElements = [ 'locality', 'property_type', 'no_of_rooms', 'price_range', 'living_surface', 'order_by', 'listing_status', 'listing_type'];
    // Make choicesInstances available globally
    window.choicesInstances = window.choicesInstances || {};
    var choicesInstances = window.choicesInstances;

    // Batch DOM reads
    var elements = choicesElements.reduce(function(acc, elementId) {
      var element = document.getElementById(elementId);
      if (element) acc[elementId] = element;
      return acc;
    }, {});

    // Batch DOM writes
    requestAnimationFrame(function() {
      Object.entries(elements).forEach(function(entry) {
        var elementId = entry[0];
        var element = entry[1];

        // Skip if this is the locality search input (not the select)
        if (elementId === 'locality' && element.getAttribute('data-google-places')) {
          return;
        }

        var config = {
          removeItemButton: true,
          noResultsText: listingsSearch.noResultsFound,
          itemSelectText: '',
          placeholder: true,
          placeholderValue: listingsSearch.filterPlaceholders[elementId] || '',
          searchEnabled: elementId === 'locality',
          shouldSort: false,
          renderChoiceLimit: 30,
          loadingText: 'Loading...',
          position: 'bottom',
        };

        choicesInstances[elementId] = new Choices(element, config);
        applyInitialFilterValue(elementId, element, choicesInstances[elementId]);

        element.addEventListener('change', function() {
          var value;
          if (element.multiple) {
            value = choicesInstances[elementId].getValue(true)
              .filter(function(v) { return v !== ''; })
              .join(',');
          } else {
            value = choicesInstances[elementId].getValue(true);
          }

          if (elementId === 'no_of_rooms' && value !== '') {
            value = value + '+';
          }

          // Reset pagination when filter changes
          urlParams.delete('paged');

          // Special handling for locality in list view
          if (elementId === 'locality' && element.multiple) {
            // Clear any existing locality search query
            urlParams.delete('search_query');

            if (value) {
              urlParams.set('locality', value);
            } else {
              urlParams.delete('locality');
            }

            // Update URL immediately for locality changes
            history.pushState(null, '', window.location.pathname + '?' + urlParams.toString());
          } else {
            updateUrlParams(elementId, value);
          }

          // Force update listings with the new filter
          updateListings(1, true).then(() => {
            // Also update map markers if map is visible and not in list view
            const listingsContainer = document.querySelector('.listings-container');
            const isMapHidden = listingsContainer?.classList.contains('map-hidden');
            
            if (!isMapHidden && mapLoaded && (elementId === 'listing_type' || elementId === 'listing_status' || elementId === 'property_type' || elementId === 'locality')) {
              return getMarkers();
            }
          });
        });
      });
    });
  }

  function applyInitialFilterValue(elementId, element, choicesInstance) {
    var valueFromUrl = urlParams.get(elementId);

    if (!valueFromUrl && elementId === 'no_of_rooms') {
      var roomsFromUrl = urlParams.get('no_of_rooms');
      if (roomsFromUrl) {
        valueFromUrl = roomsFromUrl.replace('+', '');
      }
    }

    if (!valueFromUrl) {
      return;
    }

    if (element.multiple) {
      var values = valueFromUrl.split(',').map(function(v) { return v.trim(); }).filter(Boolean);
      if (values.length) {
        choicesInstance.removeActiveItems();
        choicesInstance.setChoiceByValue(values);
      }
      return;
    }

    choicesInstance.setChoiceByValue(valueFromUrl);
  }

  function updateUrlParams(key, value) {
    var urlParams = new URLSearchParams(window.location.search);
    ensureListingStatus(urlParams);
    ensureOrderBy(urlParams);
    ensurePostsPerPage(urlParams);

    if (key === 'locality') {
        // Clear existing search query when locality changes
        urlParams.delete('s');
        urlParams.delete('post_type');
        urlParams.delete('search_type');

        if (value) {
            urlParams.set(key, value);
            // Set search_type for developments
            if (contentType === 'developments') {
                urlParams.set('search_type', 'development');
            }
        } else {
            urlParams.delete(key);
        }
    } else if (key === 'listing_type') {
        // Handle listing type filter
        if (value) {
            urlParams.set(key, value);
        } else {
            urlParams.delete(key);
        }
    } else {
        // Special handling for property_type: when 'any' is selected, remove the parameter
        if (key === 'property_type' && value === 'any') {
            urlParams.delete(key);
        } else if (value) {
            urlParams.set(key, value);
        } else {
            urlParams.delete(key);
        }
    }

    // Set listing type based on content type (only if not explicitly set by filter)
    if (contentType === 'rent' || contentType === 'both') {
        if (!urlParams.has('listing_type')) {
            urlParams.set('listing_type', contentType === 'rent' ? 'rent' : 'rent, buy');
        }
    } else if (contentType === 'listings' && !urlParams.has('listing_type')) {
        // For regular listings, default to 'buy' if no listing_type is specified
        urlParams.set('listing_type', 'buy');
    }

    var newUrl = window.location.pathname + '?' + urlParams.toString();
    history.pushState(null, '', newUrl);

    if (key === 'locality') {
        updateListings(1, true);
    }
  }

  function listingCard(listing) {
    const container = document.getElementById('listing-results');
    const options = {
        showRooms: container.dataset.showRoom === 'true',
        showFloorArea: container.dataset.showFloorArea === 'true',
        showLocation: container.dataset.showLocation === 'true',
        showTitle: container.dataset.showTitle === 'true',
        showDescription: container.dataset.showDescription === 'true',
        showPrice: container.dataset.showPrice === 'true',
        showExcerpt: container.dataset.showExcerpt === 'true',
        contentType: container.dataset.contentType,
        statusStyle: container.dataset.statusStyle || 'image',
    };

    const statusClass = listing.status ? listing.status.toLowerCase() : '';
    const hidePrice = (listing.status === 'reserved' && listing.hide_reserved_price) ||
        (listing.status === 'sold' && listing.hide_sold_price);

    let featuresHtml = '';
    if (listing.features && typeof listing.features === 'object') {
        let featuresList = [];

        if (options.showFloorArea && listing.property_type) {
            featuresList.push(listing.property_type);
        }
        if (options.showRooms && listing.features.rooms) {
            featuresList.push(listing.features.rooms);
        }
        if (options.showFloorArea && listing.features.living_surface) {
            featuresList.push(listing.features.living_surface);
        }

        // Get the separator from the container's dataset
        const separator = container.dataset.featuresSeparator || 'line';
        let separatorChar = ' | '; // Default separator

        // Set the appropriate separator character
        switch (separator) {
            case 'dot':
                separatorChar = ' • ';
                break;
            case 'dash':
                separatorChar = ' - ';
                break;
            case 'slash':
                separatorChar = ' / ';
                break;
            case 'comma':
                separatorChar = ', ';
                break;
        }

        featuresHtml = featuresList.join(separatorChar);
    }

    const imageHtml = listing.thumbnail ?
      `<img src="${listing.thumbnail}" alt="${listing.title}" loading="lazy">` :
      listingsSearch.placeholder_image ?
      `<div class="placeholder-wrapper">
              <img src="${listingsSearch.placeholder_image}"
                  alt="${listingsSearch.placeholder_text}"
                  class="placeholder-image"
                  loading="lazy">
              <div class="listing-placeholder">${listingsSearch.placeholder_text}</div>
            </div>` :
      `<div class="listing-placeholder">${listingsSearch.placeholder_text}</div>`;

    // --- Status badge logic ---
    let statusBadgeImage = '';
    let statusBadgeInline = '';
    const isDevelopment = options.contentType === 'developments';
    const showSoldInstead = !!listing.show_sold_instead_of_price;
    const showStatusBadge = (!isDevelopment && listing.status_translation) || (isDevelopment && showSoldInstead && listing.status_translation);
    if (showStatusBadge) {
      if (options.statusStyle === 'image') {
        statusBadgeImage = `<div class="listing-status ${statusClass}">${listing.status_translation}</div>`;
      } else if (options.statusStyle === 'inline') {
        statusBadgeInline = `<span class="listing-status ${statusClass}">${listing.status_translation}</span>`;
      }
    }

    // --- Price logic ---
    let priceDisplay = '';
    if (options.showPrice && !hidePrice && (!isDevelopment || (isDevelopment && !showSoldInstead))) {
        if (options.contentType === 'developments') {
            priceDisplay = `${listing.from_price}`;
        } else if (options.contentType === 'rent') {
            priceDisplay = `${listing.price} ${listingsSearch.price_per_month}`;
        } else if (options.contentType === 'both') {
            if (listing.listing_type === 'rent') {
                priceDisplay = `${listing.price} <span class="price-per-month">${listingsSearch.price_per_month}</span>`;
            } else {
                priceDisplay = `${listing.price}`;
            }
        } else {
            priceDisplay = `${listing.price}`;
        }
    }

    return `
        <a href="${listing.url}" class="listing-link" target="_blank">
            <div class="listing-card ${statusClass}">
                <div class="listing-image loading-overlay">
                    ${imageHtml}
                    ${statusBadgeImage}
                </div>
                <div class="listing-details">
                    ${statusBadgeInline}
                    ${options.showLocation ? `<div class="listing-location loading-overlay">${listing.locality}</div>` : ''}
                    ${options.showTitle ? `<div class="listing-title loading-overlay">${listing.title}</div>` : ''}
                    ${featuresHtml ? `<div class="listing-meta loading-overlay">${featuresHtml}</div>` : ''}
                    ${options.showExcerpt ? `<div class="listing-excerpt loading-overlay">${listing.excerpt}</div>` : ''}
                    ${priceDisplay ? `<div class="listing-price loading-overlay">${priceDisplay}</div>` : ''}
                </div>
            </div>
        </a>
    `;
  }

  // Helper function to calculate zoom level from bounds
  function getBoundsZoomLevel(bounds) {
    return Math.round(Math.log(360 / Math.abs(bounds.getNorthEast().lng() - bounds.getSouthWest().lng())) / Math.LN2);
  }

  // Initialize map with viewport support
  function initializeMap() {
    const listingsContainer = document.querySelector('.listings-container');
    if (listingsContainer && listingsContainer.classList.contains('map-disabled')) {
        return Promise.resolve();
    }

    if (typeof google === 'undefined' || typeof google.maps === 'undefined' ||
        !window.raMapFunctions || typeof window.raMapFunctions.initMap !== 'function') {
        console.error('Google Maps API is not loaded or map functions are not available');
        document.body.classList.remove('map-loading');
        return Promise.reject(new Error('Maps API not available'));
    }

    const urlParams = new URLSearchParams(window.location.search);
    ensureListingStatus(urlParams);
    ensureOrderBy(urlParams);
    ensurePostsPerPage(urlParams);
    const viewport_ne_lat = urlParams.get('viewport_ne_lat');
    const viewport_ne_lng = urlParams.get('viewport_ne_lng');
    const viewport_sw_lat = urlParams.get('viewport_sw_lat');
    const viewport_sw_lng = urlParams.get('viewport_sw_lng');

    let center;
    let zoom = 12;

    if (viewport_ne_lat && viewport_ne_lng && viewport_sw_lat && viewport_sw_lng) {
        // Calculate center from viewport
        const lat = (parseFloat(viewport_ne_lat) + parseFloat(viewport_sw_lat)) / 2;
        const lng = (parseFloat(viewport_ne_lng) + parseFloat(viewport_sw_lng)) / 2;
        center = new google.maps.LatLng(lat, lng);

        // Calculate appropriate zoom level
        const bounds = new google.maps.LatLngBounds(
            new google.maps.LatLng(viewport_sw_lat, viewport_sw_lng),
            new google.maps.LatLng(viewport_ne_lat, viewport_ne_lng)
        );
        zoom = getBoundsZoomLevel(bounds);
    } else {
        // Default center (can be set from your map options)
        center = new google.maps.LatLng(46.8182, 8.2275);
    }

    const mapOptions = {
        center: center,
        zoom: zoom,
        gestureHandling: 'greedy',
        clickableIcons: false,
        maxZoom: 14,
        minZoom: 3,
        mapTypeControl: false,
        fullscreenControl: false,
        streetViewControl: false,
        zoomControlOptions: {
            position: google.maps.ControlPosition.RIGHT_TOP
        },
        styles: [{
            featureType: "poi",
            elementType: "labels",
            stylers: [{
                visibility: "off"
            }]
        }]
    };

    window.raMapFunctions.initMap(mapOptions);
    mapLoaded = true;

    return getMarkers();
  }

  function updateMapVisibility(show) {
    const contentType = listingResults?.dataset.contentType;
    if (contentType === 'developments') return;

    const mapContainer = document.getElementById('map-container');
    const toggleMapCheckbox = document.getElementById('toggle-map');
    const listingsContainer = document.querySelector('.listings-container');

    if (listingsContainer && listingsContainer.classList.contains('map-disabled')) return;

    if (mapContainer) {
        mapContainer.classList.toggle('map-hidden', !show);
    }

    if (toggleMapCheckbox) {
        toggleMapCheckbox.checked = show;
    }

    // Update listings container class
    listingsContainer.classList.toggle('map-hidden', !show);

    // Track the state transition
    const wasMapHidden = listingsContainer.classList.contains('map-hidden');

    if (show && !mapLoaded) {
        initializeMap().then(() => {
            listingsContainer.classList.add('map-loading');
            return getMarkers();
        }).then(() => {
            listingsContainer.classList.remove('map-loading');
        }).catch(error => {
            listingsContainer.classList.remove('map-loading');
        });
    } else if (show && mapLoaded) {
        // Ensure we always update markers when showing map
        listingsContainer.classList.add('map-loading');
        getMarkers().then(() => {
            listingsContainer.classList.remove('map-loading');
        }).catch(error => {
            listingsContainer.classList.remove('map-loading');
        });
    }

    // Only update URL params when explicitly toggling views (not on initial load)
    if (document.readyState === 'complete') {
        if (!show) {
            urlParams.set('show_map', 'false');
        } else {
            urlParams.delete('show_map');
        }
        history.pushState(null, '', window.location.pathname + (urlParams.toString() ? '?' + urlParams.toString() : ''));
    }

    // Trigger a custom event to notify other parts of the application
    const event = new CustomEvent('mapVisibilityChanged', {
        detail: { visible: show, wasHidden: wasMapHidden }
    });
    document.dispatchEvent(event);
  }

  function initializeViewToggle() {
    const viewToggleBtns = document.querySelectorAll('.view-toggle-btn');

    viewToggleBtns.forEach(btn => {
      btn.addEventListener('click', (e) => {
        e.preventDefault();
        const view = btn.dataset.view;
        const showMap = view === 'map';

        // Update active states
        viewToggleBtns.forEach(b => b.classList.remove('active'));
        btn.classList.add('active');

        // Update map visibility
        updateMapVisibility(showMap);

        console.log('showMap', showMap);

        // If switching to list view, ensure we have viewport parameters
        if (!showMap && !urlParams.has('viewport_ne_lat')) {
          // Get current map bounds if available
          const map = window.raMapFunctions?.getMap?.();
          if (map) {
            const bounds = map.getBounds();
            if (bounds) {
              updateListingsWithViewport(bounds);
            }
          }
    }
      });
    });
  }

  // Optimize pagination handling
  function initializePagination() {
    // Remove existing event listeners from old links
    const oldLinks = document.querySelectorAll('.page-numbers');
    oldLinks.forEach(link => {
        link.removeEventListener('click', handlePaginationClick);
    });

    // Add event listeners to new links
    const paginationLinks = document.querySelectorAll('.page-numbers');
    paginationLinks.forEach(link => {
        link.addEventListener('click', handlePaginationClick);
    });
  }

  function handlePaginationClick(event) {
    event.preventDefault();
    const href = event.currentTarget.getAttribute('href');

    try {
        // Create URL object from current page URL
        const currentUrl = new URL(window.location.href);
        // Create URL object from clicked link
        const clickedUrl = new URL(href, window.location.origin);
        // Get the page number from the clicked URL
        const page = clickedUrl.searchParams.get('paged') || '1';

        document.body.classList.add('loading');

        updateListings(page).then(() => {
            // After updating listings, scroll to the top of results with offset
            const resultsElement = document.getElementById('results');
            if (resultsElement) {
                const offset = 20; // 20px offset
                const elementPosition = resultsElement.getBoundingClientRect().top;
                const offsetPosition = elementPosition + window.pageYOffset - offset;

                window.scrollTo({
                    top: offsetPosition,
                    behavior: 'smooth'
                });
            }
        }).catch(error => {
            console.error('Error updating listings:', error);
        }).finally(() => {
            document.body.classList.remove('loading');
        });
    } catch (error) {
        console.error('Error handling pagination click:', error);
    }
  }

  // Add this after your existing initializeFilters function
  function initializeFilterPagination() {
    // Get the filters container
    const filtersContainer = document.getElementById('filters');
    if (!filtersContainer) return;

    // Listen for any change events on select elements within filters
    filtersContainer.addEventListener('change', function(e) {
        if (e.target.tagName === 'SELECT') {
            urlParams.delete('paged');
            updateListings(1);
        }
    });
  }

  // Add this new function to initialize broker filters
  function initializeBrokerFilters() {
    const brokerFilters = document.querySelector('.broker-filters');
    if (!brokerFilters) return;

    // Get broker_id from the data attribute we'll add to the container
    const brokerId = brokerFilters.dataset.brokerId;
    if (!brokerId) return;

    // Ensure broker_id is set in URL params on initialization
    urlParams.set('broker_id', brokerId);

    const viewToggleBtns = brokerFilters.querySelectorAll('.view-toggle-btn');
    viewToggleBtns.forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();

            // Remove active class from all buttons
            viewToggleBtns.forEach(b => b.classList.remove('active'));
            // Add active class to clicked button
            this.classList.add('active');

            const view = this.dataset.view;

            // Always maintain broker_id while updating listing status
            urlParams.set('broker_id', brokerId);

            // Update listing status based on view
            if (view === 'forsale') {
                urlParams.set('listing_status', 'available');
            } else if (view === 'sold') {
                urlParams.set('listing_status', 'sold');
            }

            // Reset pagination when switching views
            urlParams.delete('paged');
            updateListings(1);
        });
    });

    // Set initial active state based on URL params
    const currentStatus = urlParams.get('listing_status') || 'available';
    const activeBtn = currentStatus === 'sold' ? 'sold' : 'forsale';
    const activeToggle = brokerFilters.querySelector(`.view-toggle-btn[data-view="${activeBtn}"]`);

    if (activeToggle) {
        viewToggleBtns.forEach(b => b.classList.remove('active'));
        activeToggle.classList.add('active');

        // Ensure correct initial state
        urlParams.set('broker_id', brokerId);
        urlParams.set('listing_status', currentStatus === 'sold' ? 'sold' : 'available');
    }
  }

  // Add after initializeFilters function but before initializeComponents
  function initializePriceRangeSlider() {
    const priceRangeContainer = document.querySelector('.price-range-slider');
    if (!priceRangeContainer) return;

    const slider = priceRangeContainer.querySelector('.nouislider-range');
    const minInput = priceRangeContainer.querySelector('input[name="min_price"]');
    const maxInput = priceRangeContainer.querySelector('input[name="max_price"]');
    const priceDisplay = priceRangeContainer.querySelector('.price-display');
    const filterItem = priceRangeContainer.closest('.filter-item');
    let priceLabel;

    // Get initial max price from listings if available
    let initialMaxPrice = 5000000; // Default max
    const listingElements = document.querySelectorAll('.listing-price');
    if (listingElements.length > 0) {
        initialMaxPrice = Array.from(listingElements).reduce((max, el) => {
            const price = parseInt(el.textContent.replace(/[^0-9]/g, '')) || 0;
            return price > max ? price : max;
        }, initialMaxPrice);
    }

    // Initialize noUiSlider with dynamic max
    noUiSlider.create(slider, {
        start: [0, initialMaxPrice],
        connect: true,
        step: 50000,
        range: {
            'min': [0],
            '20%': [initialMaxPrice * 0.2],
            '40%': [initialMaxPrice * 0.4],
            '60%': [initialMaxPrice * 0.6],
            '80%': [initialMaxPrice * 0.8],
            'max': [initialMaxPrice]
        },
        format: {
            to: function(value) {
                return Math.round(value);
            },
            from: function(value) {
                return Math.round(value);
            }
        }
    });

    // Setup UI elements
    function setupUIElements() {
        // Add the slider container first
        const sliderContainer = document.createElement('div');
        sliderContainer.className = 'nouislider-container';
        slider.parentNode.insertBefore(sliderContainer, slider);
        sliderContainer.appendChild(slider);

        // Create input fields container
        const inputsContainer = document.createElement('div');
        inputsContainer.className = 'price-range-inputs';

        // Create min price input group with label
        const minInputGroup = document.createElement('div');
        minInputGroup.className = 'price-input-group';
        const minLabel = document.createElement('label');
        minLabel.textContent = listingsSearch.min_price_label || 'Min Price';
        minLabel.className = 'price-input-label';
        minInputGroup.appendChild(minLabel);

        const minPriceInput = document.createElement('input');
        minPriceInput.type = 'text';
        minPriceInput.className = 'price-input';
        minPriceInput.placeholder = listingsSearch.show_price_suffix === 'true' ? 'CHF 0.-' : 'CHF 0';
        minInputGroup.appendChild(minPriceInput);

        // Create max price input group with label
        const maxInputGroup = document.createElement('div');
        maxInputGroup.className = 'price-input-group';

        const maxLabel = document.createElement('label');
        maxLabel.textContent = listingsSearch.max_price_label || 'Max Price';
        maxLabel.className = 'price-input-label';
        maxInputGroup.appendChild(maxLabel);

        const maxPriceInput = document.createElement('input');
        maxPriceInput.type = 'text';
        maxPriceInput.className = 'price-input';
        maxPriceInput.placeholder = listingsSearch.show_price_suffix === 'true' ? 'CHF 5\'000\'000.-' : 'CHF 5\'000\'000';
        maxInputGroup.appendChild(maxPriceInput);

        // Add inputs to container
        inputsContainer.appendChild(minInputGroup);
        inputsContainer.appendChild(maxInputGroup);

        // Add inputs container after the slider
        sliderContainer.after(inputsContainer);

        // Add reset and accept buttons container
        const buttonsContainer = document.createElement('div');
        buttonsContainer.className = 'price-range-buttons';
        buttonsContainer.style.display = 'flex';
        buttonsContainer.style.justifyContent = 'space-between';
        buttonsContainer.style.marginTop = '20px';

        // Add reset button
        const resetButton = document.createElement('button');
        resetButton.className = 'price-range-reset';
        resetButton.textContent = listingsSearch.reset || 'Reset';
        buttonsContainer.appendChild(resetButton);

        // Add accept button
        const acceptButton = document.createElement('button');
        acceptButton.className = 'price-range-accept';
        acceptButton.textContent = listingsSearch.accept || 'Accept';
        buttonsContainer.appendChild(acceptButton);

        // Add buttons container to price range container
        inputsContainer.after(buttonsContainer);

        // Remove price display if it exists
        if (priceDisplay) {
            priceDisplay.remove();
        }

        // Get existing price label if filter item exists
        if (filterItem) {
            priceLabel = filterItem.querySelector('.price-label');
            if (priceLabel) {
                setupDropdownBehavior();
            }
        }

        // Add accept button click handler
        acceptButton.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();

            const values = slider.noUiSlider.get().map(v => parseInt(v));
            const [min, max] = values;
            console.log('Accept button clicked - Values:', { min, max });

            // Always set both min and max price parameters
            urlParams.set('min_price', min);
            urlParams.set('max_price', max);

            console.log('Setting price parameters - min:', min, 'max:', max);

            // Reset pagination
            urlParams.delete('paged');

            // Update hidden inputs
            if (minInput) minInput.value = min;
            if (maxInput) maxInput.value = max;

            // Log current URL parameters
            console.log('Current URL params:', Object.fromEntries(urlParams.entries()));

            // Update URL without reloading the page
            const newUrl = `${window.location.pathname}?${urlParams.toString()}${window.location.hash}`;
            history.pushState({}, '', newUrl);

            // Force update listings
            if (typeof window.listingSearch !== 'undefined' && typeof window.listingSearch.updateListings === 'function') {
                window.listingSearch.updateListings(1, true);
            } else {
                updateListings(1, true);
            }

            // Close the dropdown
            priceRangeContainer.style.display = 'none';
            priceLabel.classList.remove('active');
        });

        return {
            resetButton,
            minPriceInput,
            maxPriceInput,
            acceptButton
        };
    }

    function setupDropdownBehavior() {
        // Handle click events for dropdown
        priceLabel.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();

            // Close any other open dropdowns and remove active states
            document.querySelectorAll('.price-range-slider').forEach(el => {
                if (el !== priceRangeContainer) {
                    el.style.display = 'none';
                    const label = el.closest('.filter-item')?.querySelector('.price-label');
                    if (label) label.classList.remove('active');
                }
            });

            // Toggle current dropdown
            const isVisible = priceRangeContainer.style.display === 'block';
            priceRangeContainer.style.display = isVisible ? 'none' : 'block';
            priceLabel.classList.toggle('active', !isVisible);
        });

        // Close dropdown when clicking outside
        document.addEventListener('click', (e) => {
            if (!filterItem.contains(e.target)) {
                priceRangeContainer.style.display = 'none';
                priceLabel.classList.remove('active');
            }
        });

        // Add close button for mobile only if it doesn't exist
        if (window.innerWidth <= 768 && !priceRangeContainer.querySelector('.price-range-close')) {
            const closeButton = document.createElement('button');
            closeButton.className = 'price-range-close';
            closeButton.innerHTML = listingsSearch.accept || 'Accept';
            priceRangeContainer.appendChild(closeButton);

            closeButton.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                priceRangeContainer.style.display = 'none';
                priceLabel.classList.remove('active');
            });
        }
    }

    // Format number for display
    function formatInputValue(value) {
        if (!value) return '';
        var suffix = listingsSearch.show_price_suffix === 'true' ? '.-' : '';
        return `CHF ${new Intl.NumberFormat('de-CH').format(value)}${suffix}`;
    }

    // Parse formatted number back to raw value
    function parseInputValue(value) {
        if (!value) return 0;
        return parseInt(value.replace(/[^0-9]/g, '')) || 0;
    }

    // Setup UI elements first
    const { resetButton, minPriceInput, maxPriceInput, acceptButton } = setupUIElements();

    // Update inputs when slider changes
    slider.noUiSlider.on('update', function(values) {
        const [min, max] = values.map(v => parseInt(v));
        minPriceInput.value = formatInputValue(min);
        maxPriceInput.value = formatInputValue(max);
    });

    // Handle input field changes
    function handleInputChange(input, isMin) {
        const value = parseInputValue(input.value);
        const currentValues = slider.noUiSlider.get().map(v => parseInt(v));
        const [currentMin, currentMax] = currentValues;

        if (isMin) {
            if (value > currentMax) {
                input.value = formatInputValue(currentMax);
                return;
            }
            slider.noUiSlider.set([value, null]);
        } else {
            if (value < currentMin) {
                input.value = formatInputValue(currentMin);
                return;
            }
            slider.noUiSlider.set([null, value]);
        }
    }

    // Add input event listeners with debounce
    let debounceTimer;
    minPriceInput.addEventListener('input', function(e) {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => {
            handleInputChange(e.target, true);
        }, 300);
    });

    maxPriceInput.addEventListener('input', function(e) {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => {
            handleInputChange(e.target, false);
        }, 300);
    });

    // Format inputs on blur
    minPriceInput.addEventListener('blur', function() {
        this.value = formatInputValue(parseInputValue(this.value));
    });

    maxPriceInput.addEventListener('blur', function() {
        this.value = formatInputValue(parseInputValue(this.value));
    });

    // Update URL and trigger search on slider change
    slider.noUiSlider.on('change', function(values) {
        const [min, max] = values.map(v => parseInt(v));
        console.log('Slider changed - Values:', { min, max });
        minPriceInput.value = formatInputValue(min);
        maxPriceInput.value = formatInputValue(max);
    });

    // Format the display value
    function formatDisplayValue(values) {
        const min = Math.round(values[0]);
        const max = Math.round(values[1]);
        if (max >= 5000000) {
            return `CHF ${formatInputValue(min)}+`;
        }
        return `CHF ${formatInputValue(min)} - ${formatInputValue(max)}`;
    }

    // Reset button click handler
    resetButton.addEventListener('click', function(e) {
        e.preventDefault();
        e.stopPropagation();

        console.log('Reset button clicked');

        // Reset slider
        slider.noUiSlider.set([0, slider.noUiSlider.options.range.max]);

        // Clear price parameters while preserving others
        urlParams.delete('min_price');
        urlParams.delete('max_price');
        urlParams.delete('paged');

        console.log('After reset - URL params:', Object.fromEntries(urlParams.entries()));

        // Reset inputs
        if (minInput) minInput.value = '';
        if (maxInput) maxInput.value = '';

        // Update URL without reloading the page
        const newUrl = `${window.location.pathname}?${urlParams.toString()}${window.location.hash}`;
        history.pushState({}, '', newUrl);

        // Force update listings
        if (typeof window.listingSearch !== 'undefined' && typeof window.listingSearch.updateListings === 'function') {
            window.listingSearch.updateListings(1, true);
        } else {
            updateListings(1, true);
        }

        // Keep the dropdown open on mobile
        if (window.innerWidth <= 768) {
            priceRangeContainer.style.display = 'block';
        }
    });

    // Set initial values from URL params
    const initialMin = urlParams.get('min_price');
    const initialMax = urlParams.get('max_price');

    if (initialMin || initialMax) {
        slider.noUiSlider.set([
            initialMin || 0,
            initialMax === '-1' ? 5000000 : (initialMax || 5000000)
        ]);

        // Update inputs
        if (minInput) minInput.value = initialMin || '';
        if (maxInput) maxInput.value = initialMax === '-1' ? '' : (initialMax || '');
    }
  }

  // Cache DOM elements and frequently used values
  const domElements = {
      container: document.getElementById('listing-results'),
      results: document.getElementById('results'),
      map: document.getElementById('map'),
      pagination: document.getElementById('pagination'),
      filters: document.getElementById('filters'),
      loadingOverlays: document.querySelectorAll('.loading-overlay'),
      toggleFilters: document.getElementById('toggle-filters'),
      advancedFilters: document.querySelector('.advanced-filters'),
      viewToggleBtns: document.querySelectorAll('.view-toggle-btn'),
      mapContainer: document.getElementById('map-container'),
      listingsContainer: document.querySelector('.listings-container'),
      totalsText: totalsText
  };

  // Initialize all components
  function initializeComponents() {
      if (!domElements.container) return;

      harmonizeStaticFilterLabels();

      // Keep locality input in sync with URL when using autocomplete mode.
      const localitySearchInput = document.getElementById('locality-search');
      if (localitySearchInput && urlParams.get('locality')) {
          localitySearchInput.value = urlParams.get('locality');
      }
      if (typeof window.initializeCustomPlacesAutocomplete === 'function') {
          window.initializeCustomPlacesAutocomplete();
      }

      // Initialize filters if they exist
      if (domElements.filters) {
          initializeFilters();
          initializeFilterPagination();
          initializePriceRangeSlider();
      }

      // Initialize broker filters if they exist
      initializeBrokerFilters();

      // Initialize view toggle if it exists
      if (domElements.viewToggleBtns.length > 0) {
          initializeViewToggle();
      }

      // Initialize mobile filters toggle
      if (domElements.toggleFilters && domElements.advancedFilters) {
          domElements.toggleFilters.addEventListener('click', () => {
              $(domElements.advancedFilters).toggleClass('filters-open');
          });
      }

      // Initialize pagination if it exists
      if (domElements.pagination) {
          initializePagination();
      }

      // Initialize lazy loading
      initializeLazyLoading();

      // If SSR did not provide initial cards, fetch the first page immediately.
      if (domElements.results && domElements.results.querySelectorAll('.listing-card').length === 0) {
          updateListings(1, true);
      }

      // Handle initial map visibility
      const listingsContainer = domElements.listingsContainer;
      const listingResults = domElements.container;
      
      if (listingsContainer && !listingsContainer.classList.contains('map-disabled')) {
          const showMapParam = urlParams.get('show_map');
          const isMobile = window.innerWidth <= 768;
          // Get initialShowMap from data attribute (more reliable than script tag)
          const initialShowMapAttr = listingResults?.dataset?.initialShowMap;
          const initialShowMap = initialShowMapAttr !== undefined 
              ? (initialShowMapAttr === 'true')
              : (window.listingSearch?.initialShowMap !== undefined 
                  ? (window.listingSearch.initialShowMap === true || window.listingSearch.initialShowMap === 'true')
                  : true); // Default to true for backwards compatibility

          // Determine if map should be shown: URL param overrides initial setting
          let shouldShowMap = initialShowMap;
          if (showMapParam === 'false') {
              shouldShowMap = false;
          } else if (showMapParam === 'true') {
              shouldShowMap = true;
          } else if (isMobile) {
              shouldShowMap = false;
          }

          // Set initial view toggle button states
          domElements.viewToggleBtns.forEach(btn => {
              const isMapView = btn.dataset.view === 'map';
              btn.classList.toggle('active', isMapView === shouldShowMap);
          });

          // Set initial map visibility
          if (shouldShowMap) {
              setTimeout(initializeMap, 1000);
          } else {
              updateMapVisibility(false);
          }
      }
  }

  // Update the main initialization
  $(document).ready(function() {
    // Initialize map if it exists and not already initialized
    if (!InitializationState.hasLoadedMap &&
        typeof window.raMapFunctions !== 'undefined' &&
        typeof window.raMapFunctions.initMap === 'function') {
        InitializationState.hasLoadedMap = true;
        window.raMapFunctions.initMap().then(() => {
            initializeComponents();
        });
    } else if (!InitializationState.hasLoadedMap) {
        initializeComponents();
    }
  });

  // Add intersection observer for lazy loading images
  function initializeLazyLoading() {
    if ('IntersectionObserver' in window) {
      const imageObserver = new IntersectionObserver((entries, observer) => {
        entries.forEach(entry => {
          if (entry.isIntersecting) {
            const img = entry.target;
            img.src = img.dataset.src;
            img.classList.remove('lazy');
            observer.unobserve(img);
          }
        });
      });

      document.querySelectorAll('img.lazy').forEach(img => {
        imageObserver.observe(img);
      });
    }
  }

  // Make listingSearch object available globally
  window.listingSearch = {
    updateListings: updateListings,
    updateListingsWithViewport: updateListingsWithViewport
  };

  // Re-initialize when new content is loaded
  $(document).on('contentChanged', initializeComponents);

  // Add CSS for loading overlay
  const style = document.createElement('style');
  style.textContent = `
      .map-loading-overlay {
          position: absolute;
          top: 0;
          left: 0;
          right: 0;
          bottom: 0;
          background: rgba(255, 255, 255, 0.4);
          pointer-events: none;
          opacity: 0;
          transition: opacity 0.2s ease-in-out;
      }
      .map-loading-overlay.visible {
          opacity: 1;
      }
  `;
  document.head.appendChild(style);

  function initMapHeightAdjustment() {
    // Wait for Oxygen to finish rendering
    const waitForHeader = () => {
      const header = document.querySelector('.main-header');
      if (!header) {
        // If header isn't found yet, try again in 100ms
        setTimeout(waitForHeader, 100);
        return;
      }

      const mapContainer = document.getElementById('map-container');
      const map = document.getElementById('map');

      if (!mapContainer || !map) return;

      // Set initial header height
      const setHeaderHeight = () => {
        // Use ResizeObserver to detect any size changes in the header
        if (window.ResizeObserver) {
          const resizeObserver = new ResizeObserver((entries) => {
            for (const entry of entries) {
              const headerHeight = entry.target.offsetHeight;
              document.documentElement.style.setProperty('--header-height', `${headerHeight}px`);
            }
          });
          resizeObserver.observe(header);
        }

        // Initial height set
        const headerHeight = header.offsetHeight;
        document.documentElement.style.setProperty('--header-height', `${headerHeight}px`);
      };

      let ticking = false;

      function updateMapHeight() {
        if (!ticking) {
          requestAnimationFrame(() => {
            const headerRect = header.getBoundingClientRect();
            const mapContainerRect = mapContainer.getBoundingClientRect();
            const scrollTop = window.pageYOffset || document.documentElement.scrollTop;

            // Calculate the visible portion of the header
            const visibleHeaderHeight = Math.max(0, headerRect.bottom);

            // Update the CSS variable based on scroll position
            document.documentElement.style.setProperty('--header-height', `${visibleHeaderHeight}px`);

            ticking = false;
          });
          ticking = true;
        }
      }

      // Listen for scroll events
      window.addEventListener('scroll', updateMapHeight, { passive: true });

      // Handle window resize
      window.addEventListener('resize', () => {
        setHeaderHeight();
        updateMapHeight();
      }, { passive: true });

      // Initial setup
      setHeaderHeight();
      updateMapHeight();

      // Additional check after a short delay to ensure correct height
      setTimeout(setHeaderHeight, 1000);
    };

    // Start checking for header
    waitForHeader();
  }

  // Initialize map height adjustment
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initMapHeightAdjustment);
  } else {
    initMapHeightAdjustment();
  }

  // Additional initialization after window load to catch any late DOM changes
  window.addEventListener('load', initMapHeightAdjustment);

})(jQuery, axios);

