/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
/*eslint-disable */
/* jscs:disable */
define(["Magento_PageBuilder/js/utils/object"], function (_object) {
  /**
   * Copyright 2026 Adobe
   * All Rights Reserved.
   */

  /**
   * @api
   */
  var LazyLoading = /*#__PURE__*/function () {
    "use strict";

    function LazyLoading() {}

    var _proto = LazyLoading.prototype;

    _proto.fromDom = function fromDom(value) {
      return typeof value === "string" && value.toLowerCase() === "lazy" ? "1" : "0";
    };

    _proto.toDom = function toDom(name, data) {
      var value = (0, _object.get)(data, name);
      return !value || "0" === value ? false : "lazy";
    };

    return LazyLoading;
  }();

  return LazyLoading;
});
//# sourceMappingURL=lazy-loading.js.map