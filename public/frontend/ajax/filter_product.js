$(document).ready(function () {
    var queryStringObject = {};
    if ($('.filtertrue').length > 0) {
        RefreshFilters("no");
        popTriggerList();
    }

    $(document).on('change', '.getsort', function () {

        var value = $(this).val();
        var name = $(this).attr('name');
        queryStringObject[name] = [value];
        if (value == "") {
            delete queryStringObject[name];
        }
        RefreshFilters("yes");
    });

});

function RefreshFilters(type) {
    var queryStringObject = {};
    if (type != "clear-all") {
        var value = $('.getsort option:selected').val();
        var name = $('.getsort').attr('name');
        queryStringObject[name] = [value];
        if (value == "") {
            delete queryStringObject[name];
        }
        if (type === "yes") {
            filterproducts(queryStringObject);
        }
    } else {
        filterproducts(queryStringObject);
    }
}

function filterproducts(queryStringObject) {
    // Keep the keyword and price range already in the address; only the sort
    // changes, and the listing starts again from its first page.
    var params = new URLSearchParams(window.location.search);
    params.delete('page');
    params.delete('sort');
    for (var key in queryStringObject) {
        params.set(key, queryStringObject[key].join('~'));
    }
    var query = params.toString();
    var newurl = window.location.pathname + (query ? '?' + query : '');
    if (history.pushState) {
        window.history.pushState({ path: newurl }, '', newurl);
    }
    keepSortInFilterLinks(params.get('sort'));
    $.ajax({
        url: newurl + (query ? '&' : '?') + 'json=',
        type: 'get',
        dataType: 'json',
        success: function (response) {
            $("#appendProducts").html(response.view);
        },
        error: function () { }
    });
}

// The filter column's links carry the sort, so a re-sort done in place must
// reach them too.
function keepSortInFilterLinks(sort) {
    document.querySelectorAll('[data-filter-link]').forEach(function (link) {
        var url = new URL(link.href);
        if (sort) {
            url.searchParams.set('sort', sort);
        } else {
            url.searchParams.delete('sort');
        }
        link.href = url.toString();
    });
    $('[data-filter-sort]').val(sort || '');
}
