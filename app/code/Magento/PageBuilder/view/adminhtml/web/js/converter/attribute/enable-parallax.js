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
  var EnableParallax = /*#__PURE__*/function () {
    "use strict";

    function EnableParallax() {}

    var _proto = EnableParallax.prototype;

    _proto.fromDom = function fromDom(value) {
      return value === null || value === undefined ? "0" : value;
    };

    _proto.toDom = function toDom(name, data) {
      var value = (0, _object.get)(data, name);

      if (!value || value === "0") {
        return false;
      }

      return value.toString();
    };

    return EnableParallax;
  }();

  return EnableParallax;
});
//# sourceMappingURL=enable-parallax.js.map