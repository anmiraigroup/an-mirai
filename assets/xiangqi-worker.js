'use strict';

importScripts('xiangqi-rules.js?v=324');

self.onmessage = ({data}) => {
  const {board, turn, level} = data;
  self.postMessage(self.XiangqiRules.bestMove(board, turn, level));
};
