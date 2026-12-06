'use strict';

importScripts('chinachess-rules.js?v=355');

self.onmessage = ({data}) => {
  const {board, turn, level} = data;
  self.postMessage(self.XiangqiRules.bestMove(board, turn, level));
};
